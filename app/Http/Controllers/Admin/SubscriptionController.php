<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\License;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\AuditLogger;
use App\Services\Payments\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request)
    {
        $query = Subscription::with(['customer', 'plan', 'license']);

        if ($status = $request->query('status')) {
            if (in_array($status, ['pending', 'active', 'past_due', 'cancelled', 'suspended', 'expired'], true)) {
                $query->where('status', $status);
            }
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhereHas('license', fn ($l) => $l->where('license_key_last4', 'like', "%{$search}%"));
            });
        }

        $subscriptions = $query->latest()->paginate(25)->withQueryString();
        $customers = Customer::orderBy('name')->get();
        $plans = Plan::with('product')->where('status', 'active')->orderBy('price')->get();
        $licenses = License::with('customer')->orderByDesc('id')->limit(500)->get();

        return view('admin.subscriptions.index', compact('subscriptions', 'customers', 'plans', 'licenses'));
    }

    public function show(Subscription $subscription)
    {
        $subscription->load(['customer', 'plan.product', 'license', 'transactions']);

        return view('admin.subscriptions.show', compact('subscription'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'license_id' => ['nullable', 'integer', 'exists:licenses,id'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'status' => ['required', Rule::in(['pending', 'active'])],
        ]);

        $plan = Plan::findOrFail($data['plan_id']);
        $license = ! empty($data['license_id']) ? License::findOrFail($data['license_id']) : null;

        if ($license && $license->customer_id !== (int) $data['customer_id']) {
            return back()->withErrors(['license_id' => 'The license belongs to a different customer.']);
        }

        $endsAt = $plan->billing_interval === 'lifetime'
            ? null
            : now()->addDays($plan->duration_days ?? 365);

        $subscription = Subscription::create([
            'customer_id' => $data['customer_id'],
            'license_id' => $data['license_id'] ?? null,
            'plan_id' => $plan->id,
            'status' => $data['status'],
            'billing_interval' => $plan->billing_interval,
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'gateway' => 'manual',
            'starts_at' => now(),
            'ends_at' => $endsAt,
            'next_billing_at' => $endsAt,
        ]);

        AuditLogger::log('subscription.created', $subscription, 'Created subscription for '.$plan->name);

        return redirect()->route('admin.subscriptions.show', $subscription)->with('success', 'Subscription created.');
    }

    public function extend(Request $request, Subscription $subscription)
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:3650']]);

        $this->service->extend($subscription, (int) $data['days'], $request->user());

        return back()->with('success', 'Subscription and license extended.');
    }

    public function cancel(Request $request, Subscription $subscription)
    {
        $immediately = $request->boolean('immediately');
        $this->service->cancel($subscription, $request->user(), $immediately);

        return back()->with('success', $immediately ? 'Subscription cancelled immediately.' : 'Subscription cancelled at the end of the billing period.');
    }

    public function suspend(Request $request, Subscription $subscription)
    {
        $this->service->suspend($subscription, $request->user(), true);

        return back()->with('success', 'Subscription suspended.');
    }

    public function reactivate(Request $request, Subscription $subscription)
    {
        $this->service->suspend($subscription, $request->user(), false);

        return back()->with('success', 'Subscription reactivated.');
    }

    public function changePlan(Request $request, Subscription $subscription)
    {
        $data = $request->validate(['plan_id' => ['required', 'integer', 'exists:plans,id']]);

        try {
            $this->service->changePlan($subscription, Plan::findOrFail($data['plan_id']), $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['plan_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Subscription plan changed.');
    }
}
