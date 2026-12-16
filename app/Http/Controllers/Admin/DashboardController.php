<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\Customer;
use App\Models\License;
use App\Models\Subscription;
use App\Models\Transaction;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();

        $customers = [
            'total' => Customer::count(),
            'active' => Customer::where('status', 'active')->count(),
            'suspended' => Customer::where('status', 'suspended')->count(),
            'new_30' => Customer::where('created_at', '>=', $today->copy()->subDays(29))->count(),
        ];

        $licenseCounts = License::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $activeLicenses = License::withCount(['activeActivations'])
            ->where('status', License::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->get();

        $availableSlots = 0;
        $unlimitedLicenses = 0;
        foreach ($activeLicenses as $license) {
            $limit = $license->activationLimit();
            if ($limit === null) {
                $unlimitedLicenses++;
            } else {
                $availableSlots += max(0, $limit - $license->active_activations_count);
            }
        }

        $mrr = 0.0;
        foreach (Subscription::where('status', 'active')->get() as $subscription) {
            $amount = (float) $subscription->amount;
            $mrr += match ($subscription->billing_interval) {
                'monthly' => $amount,
                'yearly' => $amount / 12,
                'lifetime' => 0,
                default => $subscription->ends_at && $subscription->starts_at
                    ? $amount / max(1, $subscription->starts_at->diffInMonths($subscription->ends_at))
                    : $amount / 12,
            };
        }

        $revenueMonth = Transaction::where('status', 'completed')
            ->where('paid_at', '>=', $today->copy()->startOfMonth())
            ->sum('amount');

        $stats = [
            'total_customers' => $customers['total'],
            'total_licenses' => $licenseCounts->sum(),
            'active_licenses' => (int) ($licenseCounts['active'] ?? 0),
            'expired_licenses' => (int) ($licenseCounts['expired'] ?? 0),
            'suspended_licenses' => (int) ($licenseCounts['suspended'] ?? 0),
            'revoked_licenses' => (int) ($licenseCounts['revoked'] ?? 0),
            'unused_licenses' => (int) ($licenseCounts['unused'] ?? 0),
            'active_websites' => Activation::where('status', Activation::STATUS_ACTIVE)->count(),
            'available_slots' => $availableSlots,
            'unlimited_licenses' => $unlimitedLicenses,
            'trial_licenses' => License::where('source', 'trial')->count(),
            'mrr' => $mrr,
            'revenue_month' => (float) $revenueMonth,
            'new_customers_30' => $customers['new_30'],
            'suspended_customers' => $customers['suspended'],
        ];

        $expiringSoon = License::with(['customer', 'plan'])
            ->where('status', License::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->orderBy('expires_at')
            ->limit(6)
            ->get();

        $recentActivations = Activation::with('license.customer', 'license.plan')
            ->latest('activated_at')
            ->limit(8)
            ->get();

        $recentDeactivations = Activation::with('license.customer', 'license.plan')
            ->whereIn('status', [Activation::STATUS_DEACTIVATED, Activation::STATUS_REMOVED])
            ->whereNotNull('deactivated_at')
            ->latest('deactivated_at')
            ->limit(8)
            ->get();

        $start = $today->copy()->subDays(29);
        $activationSeries = $this->dailySeries(Activation::query(), $start, 'activated_at');
        $deactivationSeries = $this->dailySeries(
            Activation::whereIn('status', [Activation::STATUS_DEACTIVATED, Activation::STATUS_REMOVED]),
            $start,
            'deactivated_at'
        );
        $customerSeries = $this->dailySeries(Customer::query(), $start, 'created_at');
        $websiteSeries = $this->monthlySeries(Activation::query(), 12, 'activated_at');

        $revenueSeries = Transaction::where('status', 'completed')
            ->where('paid_at', '>=', $today->copy()->subMonths(11)->startOfMonth())
            ->get()
            ->groupBy(fn ($transaction) => $transaction->paid_at?->format('Y-m'))
            ->map(fn ($group) => (float) $group->sum('amount'));

        $revenueMonths = [];
        $revenueValues = [];
        for ($i = 11; $i >= 0; $i--) {
            $month = $today->copy()->subMonths($i);
            $revenueMonths[] = $month->format('M Y');
            $revenueValues[] = (float) ($revenueSeries[$month->format('Y-m')] ?? 0);
        }

        $statusChart = [
            'labels' => ['Active', 'Expired', 'Suspended', 'Revoked', 'Unused'],
            'data' => [
                $stats['active_licenses'],
                $stats['expired_licenses'],
                $stats['suspended_licenses'],
                $stats['revoked_licenses'],
                $stats['unused_licenses'],
            ],
        ];

        return view('admin.dashboard', compact(
            'stats',
            'recentActivations',
            'recentDeactivations',
            'expiringSoon',
            'activationSeries',
            'deactivationSeries',
            'customerSeries',
            'websiteSeries',
            'revenueMonths',
            'revenueValues',
            'statusChart'
        ));
    }

    private function dailySeries($query, Carbon $start, string $column): array
    {
        $rows = $query->where($column, '>=', $start)
            ->selectRaw('DATE('.$column.') as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $data = [];
        for ($i = 0; $i < 30; $i++) {
            $day = $start->copy()->addDays($i);
            $labels[] = $day->format('M j');
            $data[] = (int) ($rows[$day->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'data' => $data];
    }

    private function monthlySeries($query, int $months, string $column): array
    {
        $start = Carbon::today()->subMonths($months - 1)->startOfMonth();

        // Aggregate in PHP so the dashboard works on every supported database
        // driver (DATE_FORMAT is MySQL-only).
        $rows = [];
        foreach ($query->where($column, '>=', $start)->pluck($column) as $value) {
            if (! $value) {
                continue;
            }

            $key = Carbon::parse($value)->format('Y-m');
            $rows[$key] = ($rows[$key] ?? 0) + 1;
        }

        $labels = [];
        $data = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->copy()->addMonths($i);
            $labels[] = $month->format('M Y');
            $data[] = (int) ($rows[$month->format('Y-m')] ?? 0);
        }

        return ['labels' => $labels, 'data' => $data];
    }
}
