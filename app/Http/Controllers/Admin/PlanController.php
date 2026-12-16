<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function knownFeatures(): array
    {
        return [
            'premium_smtp' => 'Premium SMTP',
            'email_logs' => 'Email logging',
            'analytics' => 'Analytics',
            'email_resend' => 'Resend emails',
            'export' => 'Export logs',
            'oauth' => 'OAuth providers',
            'priority_support' => 'Priority support',
            'api_access' => 'API access',
        ];
    }

    public function index()
    {
        $plans = Plan::with('product')->withCount('licenses')->orderBy('product_id')->orderBy('sort_order')->get();

        return view('admin.plans.index', compact('plans'));
    }

    public function create()
    {
        $products = Product::orderBy('name')->get();

        return view('admin.plans.create', ['products' => $products, 'features' => $this->knownFeatures()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $plan = Plan::create($data);
        AuditLogger::log('plan.created', $plan, 'Created plan '.$plan->name);

        return redirect()->route('admin.plans.index')->with('success', 'Plan created.');
    }

    public function edit(Plan $plan)
    {
        $products = Product::orderBy('name')->get();

        return view('admin.plans.edit', ['plan' => $plan, 'products' => $products, 'features' => $this->knownFeatures()]);
    }

    public function update(Request $request, Plan $plan)
    {
        $plan->update($this->validated($request, $plan));
        AuditLogger::log('plan.updated', $plan, 'Updated plan '.$plan->name);

        return redirect()->route('admin.plans.index')->with('success', 'Plan updated.');
    }

    public function destroy(Plan $plan)
    {
        if ($plan->licenses()->exists() || $plan->subscriptions()->exists()) {
            return back()->with('error', 'This plan has licenses or subscriptions. Mark it inactive instead.');
        }

        AuditLogger::log('plan.deleted', $plan, 'Deleted plan '.$plan->name);
        $plan->delete();

        return redirect()->route('admin.plans.index')->with('success', 'Plan deleted.');
    }

    private function validated(Request $request, ?Plan $plan = null): array
    {
        $interval = $request->input('billing_interval');

        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'name' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:190', 'alpha_dash', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'billing_interval' => ['required', Rule::in(['monthly', 'yearly', 'lifetime', 'custom'])],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:36500', Rule::requiredIf($interval === 'custom')],
            'max_activations' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:80'],
            'features_extra' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $features = $data['features'] ?? [];
        if (! empty($data['features_extra'])) {
            $extra = array_filter(array_map('trim', preg_split('/[,\n]+/', $data['features_extra'])));
            $features = array_merge($features, $extra);
        }

        $data['features'] = array_values(array_unique(array_filter($features)));
        $data['currency'] = strtoupper($data['currency']);
        $data['trial_days'] = (int) ($data['trial_days'] ?? 0);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $data['duration_days'] = match ($data['billing_interval']) {
            'monthly' => 30,
            'yearly' => 365,
            'lifetime' => null,
            default => (int) $data['duration_days'],
        };

        if (empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(4));
        }

        $data['max_activations'] = $request->input('max_activations') === '' || $request->input('max_activations') === null
            ? null
            : (int) $request->input('max_activations');

        return $data;
    }
}
