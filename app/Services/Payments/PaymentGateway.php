<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Transaction;

interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /**
     * Start an external checkout. Returns checkout_url and/or instructions.
     *
     * @return array{checkout_url: ?string, instructions: ?string, gateway_reference: ?string}
     */
    public function createCheckout(Transaction $transaction, Plan $plan, License $license): array;
}
