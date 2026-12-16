<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StripeGateway implements PaymentGateway
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function isConfigured(): bool
    {
        $secret = $this->settings->secret('stripe_secret_key');

        return str_starts_with($secret, 'sk_') || str_starts_with($secret, 'rk_');
    }

    public function createCheckout(Transaction $transaction, Plan $plan, License $license): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('Stripe is not configured.');
        }

        if ($plan->price <= 0) {
            throw new \RuntimeException('Stripe checkout requires a positive price.');
        }

        $successUrl = route('payments.stripe.success', ['reference' => $transaction->transaction_reference]).'?session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = route('payments.stripe.cancel', ['reference' => $transaction->transaction_reference]);

        $payload = [
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => $transaction->transaction_reference,
            'customer_email' => $transaction->customer?->email,
            'metadata[transaction_id]' => (string) $transaction->id,
            'metadata[license_id]' => (string) $license->id,
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => strtolower($plan->currency),
            'line_items[0][price_data][unit_amount]' => (int) round(((float) $plan->price) * 100),
            'line_items[0][price_data][product_data][name]' => $plan->name.' — '.$plan->billingLabel(),
            'line_items[0][price_data][product_data][description]' => $license->product->name,
        ];

        $response = Http::asForm()
            ->withToken($this->settings->secret('stripe_secret_key'))
            ->timeout(20)
            ->post('https://api.stripe.com/v1/checkout/sessions', $payload);

        if (! $response->successful()) {
            Log::warning('Stripe checkout creation failed', ['status' => $response->status()]);
            throw new \RuntimeException('The payment provider rejected the checkout request.');
        }

        $body = $response->json();

        return [
            'checkout_url' => $body['url'] ?? null,
            'instructions' => null,
            'gateway_reference' => $body['id'] ?? null,
        ];
    }

    /**
     * Verify a Stripe webhook signature and return the decoded event.
     */
    public function verifyWebhook(string $payload, string $signatureHeader): ?array
    {
        $secret = $this->settings->secret('stripe_webhook_secret');

        if ($secret === '' || $signatureHeader === '') {
            return null;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't') {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $signatures[] = $pair[1];
            }
        }

        if (! $timestamp || $signatures === [] || abs(time() - $timestamp) > 300) {
            return null;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        $valid = false;

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $valid = true;
            }
        }

        if (! $valid) {
            return null;
        }

        $event = json_decode($payload, true);

        return is_array($event) ? $event : null;
    }

    /**
     * Retrieve a completed checkout session directly from Stripe. This is used
     * as a safety net for the success redirect; it never trusts the browser.
     */
    public function retrieveSession(string $sessionId): ?array
    {
        if (! $this->isConfigured() || $sessionId === '') {
            return null;
        }

        $response = Http::withToken($this->settings->secret('stripe_secret_key'))
            ->timeout(20)
            ->get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode($sessionId));

        return $response->successful() ? $response->json() : null;
    }
}
