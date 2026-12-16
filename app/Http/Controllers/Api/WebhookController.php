<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PayPalGateway;
use App\Services\Payments\StripeGateway;
use App\Services\Payments\WooCommerceGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly StripeGateway $stripe,
        private readonly PayPalGateway $paypal,
        private readonly WooCommerceGateway $woo,
    ) {}

    public function stripe(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $event = $this->stripe->verifyWebhook($payload, (string) $request->header('Stripe-Signature'));

        if (! $event) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }

        $eventId = (string) ($event['id'] ?? '');
        if ($eventId === '') {
            return response()->json(['error' => 'missing_event_id'], 400);
        }

        if ($duplicate = $this->registerEvent('stripe', $eventId, $event)) {
            return $duplicate;
        }

        try {
            $type = (string) ($event['type'] ?? '');
            $object = $event['data']['object'] ?? [];

            if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
                $transaction = $this->findTransaction($object['metadata']['transaction_id'] ?? null);

                if ($transaction) {
                    $expected = (int) round(((float) $transaction->amount) * 100);
                    $received = (int) ($object['amount_total'] ?? 0);

                    if ($received !== $expected || ($object['payment_status'] ?? '') !== 'paid') {
                        $this->payments->fail($transaction, 'Stripe amount or payment status mismatch.');
                        $this->markEvent($eventId, 'failed');
                    } else {
                        $this->payments->complete($transaction, (string) ($object['payment_intent'] ?? $object['id']), [
                            'stripe_session_id' => $object['id'] ?? null,
                        ]);
                        $this->markEvent($eventId, 'processed');
                    }
                }
            } elseif ($type === 'checkout.session.expired') {
                $transaction = $this->findTransaction($object['metadata']['transaction_id'] ?? null);
                if ($transaction && $transaction->status === 'pending') {
                    $this->payments->fail($transaction, 'Stripe checkout expired.');
                }
                $this->markEvent($eventId, 'processed');
            } elseif ($type === 'charge.refunded') {
                $reference = $object['metadata']['transaction_reference'] ?? null;
                $transaction = $reference ? Transaction::where('transaction_reference', $reference)->first() : null;
                $transaction?->forceFill(['status' => 'refunded'])->save();
                $this->markEvent($eventId, 'processed');
            } else {
                $this->markEvent($eventId, 'ignored');
            }
        } catch (\Throwable $e) {
            Log::error('Stripe webhook processing failed', ['event' => $eventId, 'message' => $e->getMessage()]);
            $this->markEvent($eventId, 'failed');

            return response()->json(['error' => 'processing_failed'], 500);
        }

        return response()->json(['received' => true]);
    }

    public function paypal(Request $request): JsonResponse
    {
        $payload = $request->getContent();

        if (! $this->paypal->verifyWebhook($request->headers->all(), $payload)) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }

        $event = json_decode($payload, true);
        $eventId = (string) ($event['id'] ?? $request->header('PayPal-Transmission-Id', ''));

        if ($eventId === '') {
            return response()->json(['error' => 'missing_event_id'], 400);
        }

        if ($duplicate = $this->registerEvent('paypal', $eventId, is_array($event) ? $event : [])) {
            return $duplicate;
        }

        try {
            $type = (string) ($event['event_type'] ?? '');
            $resource = $event['resource'] ?? [];

            if (in_array($type, ['PAYMENT.CAPTURE.COMPLETED', 'CHECKOUT.ORDER.COMPLETED'], true)) {
                $reference = $resource['custom_id']
                    ?? $resource['purchase_units'][0]['custom_id']
                    ?? null;
                $transaction = $reference ? Transaction::where('transaction_reference', $reference)->first() : null;

                if ($transaction) {
                    $capture = $resource['amount']['value'] ?? $resource['purchase_units'][0]['amount']['value'] ?? null;
                    if ($capture !== null && abs((float) $capture - (float) $transaction->amount) > 0.01) {
                        $this->payments->fail($transaction, 'PayPal amount mismatch.');
                        $this->markEvent($eventId, 'failed');
                    } else {
                        $this->payments->complete($transaction, (string) ($resource['id'] ?? ''), [
                            'paypal_event' => $type,
                        ]);
                        $this->markEvent($eventId, 'processed');
                    }
                }
            } else {
                $this->markEvent($eventId, 'ignored');
            }
        } catch (\Throwable $e) {
            Log::error('PayPal webhook processing failed', ['event' => $eventId, 'message' => $e->getMessage()]);
            $this->markEvent($eventId, 'failed');

            return response()->json(['error' => 'processing_failed'], 500);
        }

        return response()->json(['received' => true]);
    }

    public function woocommerce(Request $request): JsonResponse
    {
        $payload = $request->getContent();

        if (! $this->woo->verifyWebhook($payload, (string) $request->header('X-WC-Webhook-Signature'))) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }

        $eventId = (string) ($request->header('X-WC-Webhook-Delivery-ID') ?: hash('sha256', $payload));
        $order = json_decode($payload, true);

        if (! is_array($order)) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        if ($duplicate = $this->registerEvent('woocommerce', $eventId, $order)) {
            return $duplicate;
        }

        try {
            $status = (string) ($order['status'] ?? '');
            $reference = $order['license_reference'] ?? null;

            foreach ($order['meta_data'] ?? [] as $meta) {
                if (in_array($meta['key'] ?? '', ['_license_reference', 'license_reference'], true)) {
                    $reference = $meta['value'] ?? $reference;
                }
            }

            $transaction = $reference ? Transaction::where('transaction_reference', $reference)->first() : null;

            if ($transaction && in_array($status, ['completed', 'processing'], true)) {
                if (abs((float) ($order['total'] ?? 0) - (float) $transaction->amount) > 0.01) {
                    $this->payments->fail($transaction, 'WooCommerce order total mismatch.');
                    $this->markEvent($eventId, 'failed');
                } else {
                    $this->payments->complete($transaction, 'woo-'.($order['id'] ?? $eventId), [
                        'woocommerce_order_id' => $order['id'] ?? null,
                    ]);
                    $this->markEvent($eventId, 'processed');
                }
            } else {
                $this->markEvent($eventId, 'ignored');
            }
        } catch (\Throwable $e) {
            Log::error('WooCommerce webhook processing failed', ['event' => $eventId, 'message' => $e->getMessage()]);
            $this->markEvent($eventId, 'failed');

            return response()->json(['error' => 'processing_failed'], 500);
        }

        return response()->json(['received' => true]);
    }

    private function findTransaction(mixed $id): ?Transaction
    {
        return is_numeric($id) ? Transaction::find((int) $id) : null;
    }

    private function registerEvent(string $gateway, string $eventId, array $payload): ?JsonResponse
    {
        try {
            WebhookEvent::create([
                'gateway' => $gateway,
                'event_id' => $eventId,
                'payload' => $payload,
                'status' => 'processing',
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        return null;
    }

    private function markEvent(string $eventId, string $status): void
    {
        WebhookEvent::where('event_id', $eventId)->update([
            'status' => $status,
            'processed_at' => now(),
        ]);
    }
}
