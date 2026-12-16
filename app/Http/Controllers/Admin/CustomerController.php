<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\AuditLogger;
use App\Services\LicenseAdminService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function __construct(private readonly LicenseAdminService $licenses) {}

    public function index(Request $request)
    {
        $query = Customer::query()->withCount(['licenses', 'subscriptions']);

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('company', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            if (in_array($status, ['active', 'suspended', 'archived'], true)) {
                $query->where('status', $status);
            }
        }

        $customers = $query->latest()->paginate(20)->withQueryString();

        return view('admin.customers.index', compact('customers'));
    }

    public function create()
    {
        return view('admin.customers.create');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $customer = Customer::create($data);

        AuditLogger::log('customer.created', $customer, 'Created customer '.$customer->email);

        return redirect()->route('admin.customers.show', $customer)->with('success', 'Customer created.');
    }

    public function show(Customer $customer)
    {
        $customer->load([
            'licenses.plan',
            'licenses.product',
            'licenses.activations',
            'subscriptions.plan',
            'transactions',
        ]);

        $activations = $customer->activations()->with('license.plan')->latest('activated_at')->limit(50)->get();

        return view('admin.customers.show', compact('customer', 'activations'));
    }

    public function edit(Customer $customer)
    {
        return view('admin.customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $data = $this->validated($request, $customer);
        $customer->update($data);

        AuditLogger::log('customer.updated', $customer, 'Updated customer '.$customer->email);

        return redirect()->route('admin.customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function suspend(Request $request, Customer $customer)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->licenses->suspendCustomer($customer, $request->user(), true, $request->input('reason'));

        return back()->with('success', 'Customer suspended. All license verifications for this customer will be rejected.');
    }

    public function restore(Customer $customer)
    {
        $this->licenses->suspendCustomer($customer, request()->user(), false);

        return back()->with('success', 'Customer restored.');
    }

    public function archive(Customer $customer)
    {
        $customer->update(['status' => 'archived']);
        AuditLogger::log('customer.archived', $customer, 'Archived customer '.$customer->email);

        return back()->with('success', 'Customer archived.');
    }

    public function destroy(Customer $customer)
    {
        abort_unless(request()->user()->canManageLicenses(), 403);

        if ($customer->licenses()->exists()) {
            $customer->update(['status' => 'archived']);
            AuditLogger::log('customer.archived', $customer, 'Archived customer with licenses');

            return redirect()->route('admin.customers.index')->with('success', 'Customer has licenses and was archived instead of deleted.');
        }

        AuditLogger::log('customer.deleted', $customer, 'Deleted customer '.$customer->email);
        $customer->delete();

        return redirect()->route('admin.customers.index')->with('success', 'Customer deleted.');
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190', Rule::unique('customers', 'email')->ignore($customer?->id)],
            'company' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(['active', 'suspended', 'archived'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
