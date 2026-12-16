<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Services\AuditLogger;
use App\Services\LicenseAdminService;
use Illuminate\Http\Request;

class WebsiteController extends Controller
{
    public function __construct(private readonly LicenseAdminService $service) {}

    public function index(Request $request)
    {
        $query = Activation::with(['license.customer', 'license.plan', 'license.product']);

        if ($status = $request->query('status')) {
            if (in_array($status, ['active', 'deactivated', 'removed', 'blocked'], true)) {
                $query->where('status', $status);
            }
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('site_url', 'like', "%{$search}%")
                    ->orWhere('site_name', 'like', "%{$search}%")
                    ->orWhereHas('license.customer', fn ($c) => $c->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            });
        }

        if ($licenseId = $request->query('license_id')) {
            $query->where('license_id', (int) $licenseId);
        }

        $websites = $query->latest('activated_at')->paginate(25)->withQueryString();
        $licenses = License::with('customer')->orderByDesc('id')->limit(200)->get();

        return view('admin.websites.index', compact('websites', 'licenses'));
    }

    public function show(Activation $activation)
    {
        $activation->load([
            'license.customer',
            'license.plan',
            'license.product',
            'apiLogs' => fn ($q) => $q->latest('id')->limit(20),
        ]);

        $events = LicenseEvent::with('activation')
            ->where('license_id', $activation->license_id)
            ->latest('id')
            ->limit(20)
            ->get();

        $targets = License::with(['customer', 'plan'])
            ->where('id', '!=', $activation->license_id)
            ->where('product_id', $activation->license->product_id)
            ->whereIn('status', [License::STATUS_ACTIVE, License::STATUS_UNUSED])
            ->limit(200)
            ->get();

        return view('admin.websites.show', compact('activation', 'events', 'targets'));
    }

    public function deactivate(Request $request, Activation $activation)
    {
        $this->service->deactivateActivation($activation, $request->user(), $request->input('reason'));

        return back()->with('success', 'Website deactivated. The slot has been released.');
    }

    public function remove(Request $request, Activation $activation)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->service->removeActivation($activation, $request->user(), $request->input('reason'));

        return back()->with('success', 'Website removed from the license. Its token is no longer accepted.');
    }

    public function block(Request $request, Activation $activation)
    {
        $this->service->blockActivation($activation, $request->user(), true);

        return back()->with('success', 'Website blocked. Re-activation will be refused.');
    }

    public function unblock(Request $request, Activation $activation)
    {
        $this->service->blockActivation($activation, $request->user(), false);

        return back()->with('success', 'Website unblocked. The site can activate again if a slot is free.');
    }

    public function reassign(Request $request, Activation $activation)
    {
        $data = $request->validate(['license_id' => ['required', 'integer', 'exists:licenses,id']]);

        try {
            $this->service->reassign($activation, License::findOrFail($data['license_id']), $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['license_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Website reassigned. The site must re-activate to receive a new token.');
    }

    public function notes(Request $request, Activation $activation)
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);
        $activation->update(['notes' => $data['notes']]);
        AuditLogger::log('activation.notes_updated', $activation, null);

        return back()->with('success', 'Notes saved.');
    }

    public function bulkRemove(Request $request)
    {
        $data = $request->validate([
            'activation_ids' => ['required', 'array', 'min:1', 'max:200'],
            'activation_ids.*' => ['integer', 'exists:activations,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $count = 0;
        foreach (Activation::whereIn('id', $data['activation_ids'])->get() as $activation) {
            $this->service->removeActivation($activation, $request->user(), $data['reason'] ?? 'Bulk removal');
            $count++;
        }

        AuditLogger::log('activation.bulk_removed', null, $count.' websites removed in bulk');

        return back()->with('success', $count.' website(s) removed.');
    }
}
