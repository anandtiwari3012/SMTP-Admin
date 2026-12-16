<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request)
    {
        $query = Transaction::with(['customer', 'license', 'subscription']);

        if ($status = $request->query('status')) {
            if (in_array($status, ['pending', 'completed', 'failed', 'refunded', 'superseded', 'awaiting_refund'], true)) {
                $query->where('status', $status);
            }
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_reference', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            });
        }

        $transactions = $query->latest()->paginate(25)->withQueryString();

        $stats = [
            'revenue' => Transaction::where('status', 'completed')->sum('amount'),
            'pending' => Transaction::where('status', 'pending')->sum('amount'),
            'this_month' => Transaction::where('status', 'completed')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
        ];

        $licenses = License::with(['customer', 'product'])->orderByDesc('id')->limit(500)->get();
        $plans = Plan::with('product')->where('status', 'active')->orderBy('name')->get();

        return view('admin.transactions.index', compact('transactions', 'stats', 'licenses', 'plans'));
    }

    public function show(Transaction $transaction)
    {
        $transaction->load(['customer', 'license.plan', 'subscription.plan']);

        return view('admin.transactions.show', compact('transaction'));
    }

    public function record(Request $request)
    {
        $data = $request->validate([
            'license_id' => ['required', 'integer', 'exists:licenses,id'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'method' => ['required', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:190'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $license = License::findOrFail($data['license_id']);
        $plan = Plan::findOrFail($data['plan_id']);

        if ((int) $plan->product_id !== (int) $license->product_id) {
            return back()->withErrors(['plan_id' => 'The plan belongs to a different product than the license.']);
        }

        if ($data['reference'] && Transaction::where('transaction_reference', $data['reference'])->exists()) {
            return back()->withErrors(['reference' => 'That transaction reference already exists.']);
        }

        $transaction = $this->payments->recordManual(
            $request->user(),
            $license,
            $plan,
            (float) $data['amount'],
            $data['method'],
            $data['reference'] ?? null,
            ['notes' => $data['notes'] ?? null]
        );

        AuditLogger::log('payment.recorded', $transaction, 'Manual payment '.$transaction->transaction_reference);

        return redirect()->route('admin.transactions.show', $transaction)->with('success', 'Payment recorded and license updated.');
    }

    public function markPaid(Request $request, Transaction $transaction)
    {
        if ($transaction->status !== 'pending') {
            return back()->with('error', 'Only pending transactions can be confirmed. Current status: '.$transaction->status.'.');
        }

        $this->payments->complete($transaction, 'manual-confirmation-'.$request->user()->id, [
            'confirmed_by' => $request->user()->id,
        ]);

        AuditLogger::log('payment.confirmed', $transaction, 'Manually confirmed payment');

        return back()->with('success', 'Transaction marked as paid.');
    }

    public function refund(Transaction $transaction)
    {
        /*
         * Superseded and awaiting_refund transactions may have been charged
         * even though they did not extend the licence, so an administrator
         * must be able to record the refund against the same record.
         */
        if (! in_array($transaction->status, ['completed', 'superseded', 'awaiting_refund'], true)) {
            return back()->with('error', 'Only completed, superseded or awaiting-refund transactions can be refunded.');
        }

        $transaction->forceFill(['status' => 'refunded'])->save();
        AuditLogger::log('payment.refunded', $transaction, 'Transaction refunded');

        return back()->with('success', 'Transaction marked as refunded. Review the license manually.');
    }
}
