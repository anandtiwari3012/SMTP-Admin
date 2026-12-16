<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\License;
use App\Models\Plan;
use App\Models\Product;
use App\Services\LicenseAdminService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ActivationKeyController extends Controller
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
                $q->where('license_key_last4', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            });
        }

        $licenses = $query->latest()->paginate(25)->withQueryString();
        $products = Product::where('status', 'active')->orderBy('name')->get();
        $plans = Plan::with('product')->where('status', 'active')->orderBy('name')->get();
        $customers = Customer::where('status', 'active')->orderBy('name')->get();

        return view('admin.activation-keys.index', compact('licenses', 'products', 'plans', 'customers'));
    }

    public function generate(Request $request)
    {
        $productId = $request->input('product_id');

        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('product_id', $productId)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9]+$/'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'activation_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', Rule::in(['manual', 'trial', 'purchase'])],
        ]);

        $result = $this->service->generate($data, $request->user());

        $request->session()->flash('generated_keys', $result['keys']);
        $request->session()->flash('generated_license_ids', collect($result['licenses'])->pluck('id')->all());

        return redirect()->route('admin.activation-keys.index')
            ->with('success', count($result['keys']).' key(s) generated. Copy them now — plaintext keys are never stored.');
    }
}
