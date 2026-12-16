<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\SettingsService;

class WooCommerceGateway implements PaymentGateway
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'woocommerce';
    }

    public function label(): string
    {
        return 'WooCommerce checkout';
    }

    public function isConfigured(): bool
    {
        return $this->settings->secret('woocommerce_checkout_url') !== ''
            && $this->settings->secret('woocommerce_webhook_secret') !== '';
    }

    public function createCheckout(Transaction $transaction, Plan $plan, License $license): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('WooCommerce is not configured.');
        }

        $base = rtrim($this->settings->secret('woocommerce_checkout_url'), '/');
        $url = add_query_arg_compat([
            'add-to-cart' => $this->settings->secret('woocommerce_product_id') ?: null,
            'license_reference' => $transaction->transaction_reference,
            'plan' => $plan->slug,
            'quantity' => 1,
        ], $base);

        return [
            'checkout_url' => $url,
            'instructions' => 'Complete the order in the store. Your license is renewed after the store confirms payment.',
            'gateway_reference' => null,
        ];
    }

    public function verifyWebhook(string $payload, string $signature): bool
    {
        $secret = $this->settings->secret('woocommerce_webhook_secret');

        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(base64_encode(hash_hmac('sha256', $payload, $secret, true)), $signature);
    }
}

function add_query_arg_compat(array $args, string $url): string
{
    $args = array_filter($args, static fn ($value) => $value !== null && $value !== '');
    $separator = str_contains($url, '?') ? '&' : '?';

    return $url.$separator.http_build_query($args);
}
