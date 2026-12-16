<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\SettingsService;

class ManualGateway implements PaymentGateway
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Bank transfer / manual invoice';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function createCheckout(Transaction $transaction, Plan $plan, License $license): array
    {
        return [
            'checkout_url' => null,
            'instructions' => 'Your invoice reference is '.$transaction->transaction_reference.'. An administrator will confirm your payment. Your license renews automatically once payment is recorded.',
            'gateway_reference' => null,
        ];
    }
}
