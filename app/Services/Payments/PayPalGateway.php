<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayPalGateway implements PaymentGateway
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'PayPal';
    }

    public function isConfigured(): bool
    {
        return $this->settings->secret('paypal_client_id') !== ''
            && $this->settings->secret('paypal_secret') !== '';
    }

    public function createCheckout(Transaction $transaction, Plan $plan, License $license): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('PayPal is not configured.');
        }

        $token = $this->accessToken();
        $response = Http::withToken($token)
            ->timeout(20)
            ->post($this->baseUrl().'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $transaction->transaction_reference,
                    'custom_id' => $transaction->transaction_reference,
                    'description' => $plan->name.' — '.$license->product->name,
                    'amount' => [
                        'currency_code' => strtoupper($plan->currency),
                        'value' => number_format((float) $plan->price, 2, '.', ''),
                    ],
                ]],
                'application_context' => [
                    'brand_name' => $this->settings->get('company_name'),
                    'user_action' => 'PAY_NOW',
                    'return_url' => route('payments.paypal.return', ['reference' => $transaction->transaction_reference]),
                    'cancel_url' => route('payments.paypal.cancel', ['reference' => $transaction->transaction_reference]),
                ],
            ]);

        if (! $response->successful()) {
            Log::warning('PayPal order creation failed', ['status' => $response->status()]);
            throw new \RuntimeException('PayPal rejected the checkout request.');
        }

        $body = $response->json();
        $approve = null;
        foreach ($body['links'] ?? [] as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                $approve = $link['href'] ?? null;
            }
        }

        return [
            'checkout_url' => $approve,
            'instructions' => null,
            'gateway_reference' => $body['id'] ?? null,
        ];
    }

    /**
     * Capture an approved order after the buyer returns from PayPal. The
     * amount is re-read from PayPal, never from the browser.
     *
     * @return array{ok: bool, capture_id: ?string, message: string}
     */
    public function capture(string $orderId): array
    {
        try {
            $response = Http::withToken($this->accessToken())
                ->timeout(25)
                ->withBody('{}', 'application/json')
                ->post($this->baseUrl().'/v2/checkout/orders/'.rawurlencode($orderId).'/capture');

            $body = $response->json();

            if ($response->successful() && ($body['status'] ?? '') === 'COMPLETED') {
                return [
                    'ok' => true,
                    'capture_id' => $body['purchase_units'][0]['payments']['captures'][0]['id'] ?? $orderId,
                    'message' => 'Payment captured.',
                ];
            }

            return ['ok' => false, 'capture_id' => null, 'message' => 'PayPal did not complete the payment.'];
        } catch (\Throwable $e) {
            Log::warning('PayPal capture error', ['message' => $e->getMessage()]);

            return ['ok' => false, 'capture_id' => null, 'message' => 'PayPal could not be reached.'];
        }
    }

    public function verifyWebhook(array $headers, string $payload): bool
    {
        $webhookId = $this->settings->secret('paypal_webhook_id');
        if ($webhookId === '' || ! $this->isConfigured()) {
            return false;
        }

        $required = ['transmission-id', 'transmission-time', 'cert-url', 'auth-algo', 'transmission-sig'];
        foreach ($required as $name) {
            if (empty($headers[$name][0] ?? null)) {
                return false;
            }
        }

        try {
            $response = Http::withToken($this->accessToken())
                ->timeout(20)
                ->post($this->baseUrl().'/v1/notifications/verify-webhook-signature', [
                    'auth_algo' => $headers['auth-algo'][0],
                    'cert_url' => $headers['cert-url'][0],
                    'transmission_id' => $headers['transmission-id'][0],
                    'transmission_sig' => $headers['transmission-sig'][0],
                    'transmission_time' => $headers['transmission-time'][0],
                    'webhook_id' => $webhookId,
                    'webhook_event' => json_decode($payload, true),
                ]);

            return $response->successful()
                && ($response->json('verification_status') === 'SUCCESS');
        } catch (\Throwable $e) {
            Log::warning('PayPal webhook verification error', ['message' => $e->getMessage()]);

            return false;
        }
    }

    public function accessToken(): string
    {
        $cacheKey = 'paypal:access-token:'.md5($this->settings->secret('paypal_client_id'));

        return cache()->remember($cacheKey, 3000, function () {
            $response = Http::asForm()
                ->withBasicAuth(
                    $this->settings->secret('paypal_client_id'),
                    $this->settings->secret('paypal_secret')
                )
                ->timeout(20)
                ->post($this->baseUrl().'/v1/oauth2/token', ['grant_type' => 'client_credentials']);

            if (! $response->successful()) {
                throw new \RuntimeException('Unable to authenticate with PayPal.');
            }

            return (string) $response->json('access_token');
        });
    }

    private function baseUrl(): string
    {
        return $this->settings->secret('paypal_mode') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }
}
