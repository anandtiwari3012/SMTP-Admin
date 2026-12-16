<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PayPalGateway;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\Request;

class PaymentReturnController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly StripeGateway $stripe,
        private readonly PayPalGateway $paypal,
    ) {}

    public function stripeSuccess(Request $request, string $reference)
    {
        $transaction = Transaction::where('transaction_reference', $reference)->firstOrFail();
        $sessionId = (string) $request->query('session_id', '');
        $session = $sessionId !== '' ? $this->stripe->retrieveSession($sessionId) : null;

        if ($session
            && ($session['client_reference_id'] ?? '') === $reference
            && ($session['payment_status'] ?? '') === 'paid'
            && (int) ($session['amount_total'] ?? 0) === (int) round(((float) $transaction->amount) * 100)
        ) {
            $this->payments->complete($transaction, (string) ($session['payment_intent'] ?? $session['id']), [
                'stripe_session_id' => $sessionId,
            ]);
        }

        return view('payments.result', [
            'title' => 'Payment received',
            'success' => $transaction->fresh()->status === 'completed',
            'reference' => $reference,
            'transaction' => $transaction->fresh(),
        ]);
    }

    public function stripeCancel(string $reference)
    {
        $transaction = Transaction::where('transaction_reference', $reference)->firstOrFail();

        return view('payments.result', [
            'title' => 'Payment cancelled',
            'success' => false,
            'reference' => $reference,
            'transaction' => $transaction,
        ]);
    }

    public function paypalReturn(string $reference)
    {
        $transaction = Transaction::where('transaction_reference', $reference)->firstOrFail();
        $orderId = (string) ($transaction->metadata['gateway_reference'] ?? '');

        if ($transaction->status !== 'completed' && $orderId !== '') {
            $capture = $this->paypal->capture($orderId);
            if ($capture['ok']) {
                $this->payments->complete($transaction, (string) $capture['capture_id'], ['paypal_order_id' => $orderId]);
            }
        }

        return view('payments.result', [
            'title' => 'Payment status',
            'success' => $transaction->fresh()->status === 'completed',
            'reference' => $reference,
            'transaction' => $transaction->fresh(),
        ]);
    }

    public function paypalCancel(string $reference)
    {
        $transaction = Transaction::where('transaction_reference', $reference)->firstOrFail();

        return view('payments.result', [
            'title' => 'Payment cancelled',
            'success' => false,
            'reference' => $reference,
            'transaction' => $transaction,
        ]);
    }
}
