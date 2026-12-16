<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\License;
use App\Models\Plan;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\LicenseAdminService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LicenseController extends Controller
{
    public function __construct(private readonly LicenseAdminService $service) {}

    public function index(Request $request)
    {
        $query = License::with(['customer', 'product', 'plan'])->withCount('activeActivations');

        if ($status = $request->query('status')) {
            if (in_array($status, License::STATUSES, true)) {
                $query->where('status', $status);
            }
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('license_key_last4', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($c) use ($search) {
                        $c->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $licenses = $query->latest()->paginate(25)->withQueryString();

        return view('admin.licenses.index', compact('licenses'));
    }

    public function create()
    {
        $products = Product::where('status', 'active')->orderBy('name')->get();
        $plans = Plan::with('product')->where('status', 'active')->orderBy('name')->get();
        $customers = Customer::where('status', 'active')->orderBy('name')->get();

        return view('admin.licenses.create', compact('products', 'plans', 'customers'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $result = $this->service->generate($data, $request->user());

        $request->session()->flash('generated_keys', $result['keys']);
        $request->session()->flash('generated_license_ids', collect($result['licenses'])->pluck('id')->all());

        return redirect()->route('admin.licenses.index')
            ->with('success', count($result['keys']).' license key(s) generated. Copy the keys now — they cannot be shown again.');
    }

    public function show(License $license)
    {
        $license->load([
            'customer',
            'product',
            'plan',
            'activations' => fn ($q) => $q->latest('activated_at'),
            'subscriptions.plan',
            'transactions',
            'events.activation',
            'creator',
        ]);

        return view('admin.licenses.show', compact('license'));
    }

    public function edit(License $license)
    {
        $plans = Plan::with('product')->where('product_id', $license->product_id)->orderBy('name')->get();
        $customers = Customer::orderBy('name')->get();

        return view('admin.licenses.edit', compact('license', 'plans', 'customers'));
    }

    public function update(Request $request, License $license)
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('product_id', $license->product_id)],
            'activation_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($data['activation_limit'] !== null && $data['activation_limit'] !== '') {
            $active = $license->activeActivations()->count();
            if ((int) $data['activation_limit'] < $active) {
                return back()->withErrors(['activation_limit' => "This license has {$active} active websites."])->withInput();
            }
        }

        $license->fill($data)->save();

        AuditLogger::log('license.updated', $license, 'Updated license details');

        return redirect()->route('admin.licenses.show', $license)->with('success', 'License updated.');
    }

    public function suspend(Request $request, License $license)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->service->suspend($license, $request->user(), $request->input('reason'));

        return back()->with('success', 'License suspended. Websites will be locked on their next verification.');
    }

    public function reactivate(Request $request, License $license)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->service->reactivate($license, $request->user(), $request->input('reason'));

        return back()->with('success', 'License reactivated.');
    }

    public function revoke(Request $request, License $license)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->service->revoke($license, $request->user(), $request->input('reason'));

        return back()->with('success', 'License revoked and all website tokens invalidated.');
    }

    public function extend(Request $request, License $license)
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($license->expires_at === null) {
            return back()->withErrors(['days' => 'This is a lifetime license; it does not expire.']);
        }

        $this->service->extend($license, (int) $data['days'], $request->user(), $data['reason'] ?? null);

        return back()->with('success', 'License extended by '.$data['days'].' days.');
    }

    public function changePlan(Request $request, License $license)
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('product_id', $license->product_id)],
        ]);

        try {
            $this->service->changePlan($license, Plan::findOrFail($data['plan_id']), $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['plan_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Plan changed.');
    }

    public function renew(Request $request, License $license)
    {
        if ($license->expires_at === null) {
            return back()->with('error', 'This is a lifetime licence, so there is nothing to renew.');
        }

        $data = $request->validate([
            'period' => ['required', Rule::in(['monthly', 'yearly', 'plan', 'custom'])],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650', 'required_if:period,custom'],
        ]);

        $days = match ($data['period']) {
            'monthly' => 30,
            'yearly' => 365,
            'custom' => (int) $data['days'],
            default => max(1, (int) ($license->plan?->duration_days ?? 365)),
        };

        $this->service->renew($license, $days, $request->user(), 'Renewed from the dashboard');

        return back()->with('success', 'Licence renewed for '.$days.' days. The customer will see the new expiry after verification.');
    }

    /**
     * Replace the stored key with a fresh one and email it to the customer.
     * The plaintext value is flashed once so the administrator can copy it.
     */
    public function emailKey(Request $request, License $license)
    {
        try {
            $key = $this->service->reissueKey($license, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()
            ->with('success', 'A new activation key was emailed to '.$license->customer->email.'. Any website still using the old key has been disconnected.')
            ->with('new_license_key', $key);
    }

    public function destroy(License $license)
    {
        try {
            $this->service->deleteUnused($license);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.licenses.index')->with('success', 'Unused key deleted.');
    }

    public function activateSite(Request $request, License $license)
    {
        $data = $request->validate([
            'site_url' => ['required', 'url:http,https', 'max:2048'],
            'site_name' => ['nullable', 'string', 'max:190'],
            'environment' => ['required', Rule::in(['production', 'staging', 'development', 'local'])],
        ]);

        try {
            $result = $this->service->activateSite(
                $license,
                $data['site_url'],
                $data['site_name'] ?? null,
                $data['environment'],
                $request->user()
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['site_url' => $e->getMessage()]);
        }

        return redirect()->route('admin.websites.show', $result['activation'])
            ->with('success', 'Website activated manually.')
            ->with('manual_activation_token', $result['token']);
    }

    private function validated(Request $request): array
    {
        $productId = $request->input('product_id');

        return $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('product_id', $productId)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9]+$/'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'activation_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', Rule::in(['manual', 'trial', 'purchase'])],
        ]);
    }
}
