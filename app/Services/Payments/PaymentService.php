<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LicenseKeyService;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        private readonly PaymentManager $manager,
        private readonly LicenseKeyService $keys,
        private readonly NotificationService $notifications,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Create a pending subscription/invoice and hand off to the chosen gateway.
     *
     * @return array{reference: string, amount: float, currency: string, gateway: string, checkout_url: ?string, instructions: ?string, status: string}
     */
    public function checkout(License $license, Plan $plan, string $gatewayKey): array
    {
        $license->loadMissing(['customer', 'product', 'plan']);
        $gateway = $this->manager->gateway($gatewayKey);

        if (! $gateway || ! $gateway->isConfigured()) {
            throw new \RuntimeException('The selected payment method is not available.');
        }

        if (! $plan->isActive()) {
            throw new \RuntimeException('This plan is not available for purchase.');
        }

        if ((int) $plan->product_id !== (int) $license->product_id) {
            throw new \RuntimeException('The plan does not belong to this product.');
        }

        if (! $license->customer) {
            throw new \RuntimeException('This license is not linked to a customer account. Please contact support.');
        }

        $active = $license->activeActivations()->count();
        if ($plan->max_activations !== null && $active > $plan->max_activations) {
            throw new \RuntimeException('This license already uses '.$active.' websites; the selected plan only allows '.$plan->max_activations.' websites. Remove websites before downgrading.');
        }

        $reference = $this->keys->newReference();

        $result = DB::transaction(function () use ($license, $plan, $reference, $gatewayKey) {
            $subscription = Subscription::create([
                'customer_id' => $license->customer_id,
                'license_id' => $license->id,
                'plan_id' => $plan->id,
                'status' => 'pending',
                'billing_interval' => $plan->billing_interval,
                'amount' => $plan->price,
                'currency' => $plan->currency,
                'gateway' => $gatewayKey,
                'starts_at' => now(),
            ]);

            $transaction = Transaction::create([
                'customer_id' => $license->customer_id,
                'subscription_id' => $subscription->id,
                'license_id' => $license->id,
                'amount' => $plan->price,
                'currency' => $plan->currency,
                'payment_method' => $gatewayKey,
                'gateway' => $gatewayKey,
                'transaction_reference' => $reference,
                'status' => 'pending',
                'metadata' => ['plan_id' => $plan->id, 'plan_slug' => $plan->slug],
            ]);

            $transaction->load('customer');

            return [$subscription, $transaction];
        });

        [$subscription, $transaction] = $result;

        // A zero-price plan is fulfilled immediately; there is nothing to charge.
        if ((float) $plan->price <= 0) {
            $this->complete($transaction, 'free-'.$reference, ['gateway' => 'free']);

            return [
                'reference' => $reference,
                'amount' => 0.0,
                'currency' => $plan->currency,
                'gateway' => $gatewayKey,
                'checkout_url' => null,
                'instructions' => 'The plan is free. Your license has been activated immediately.',
                'status' => 'completed',
            ];
        }

        try {
            $handoff = $gateway->createCheckout($transaction, $plan, $license);
        } catch (\Throwable $e) {
            $transaction->forceFill([
                'status' => 'failed',
                'metadata' => array_merge($transaction->metadata ?? [], ['error' => $e->getMessage()]),
            ])->save();

            throw $e;
        }

        if ($handoff['gateway_reference']) {
            $transaction->forceFill([
                'metadata' => array_merge($transaction->metadata ?? [], [
                    'gateway_reference' => $handoff['gateway_reference'],
                ]),
            ])->save();
        }

        AuditLogger::log('checkout.created', $transaction, 'Checkout '.$reference.' via '.$gatewayKey.' for '.$plan->name);

        if ($license->customer) {
            $this->notifications->send('subscription.pending', $license->customer->email, [
                'customer_name' => $license->customer->name,
                'plan_name' => $plan->name,
                'amount' => number_format((float) $plan->price, 2),
                'currency' => $plan->currency,
                'reference' => $reference,
            ]);
        }

        return [
            'reference' => $reference,
            'amount' => (float) $plan->price,
            'currency' => $plan->currency,
            'gateway' => $gatewayKey,
            'checkout_url' => $handoff['checkout_url'],
            'instructions' => $handoff['instructions'],
            'status' => 'pending',
        ];
    }

    /**
     * Fulfil a payment. Safe to call repeatedly with the same transaction.
     */
    public function complete(Transaction $transaction, string $gatewayReference, array $meta = []): Transaction
    {
        return DB::transaction(function () use ($transaction, $gatewayReference, $meta) {
            $snapshot = Transaction::with(['subscription.plan', 'license.customer'])->findOrFail($transaction->id);

            $subscription = $snapshot->subscription;
            $plan = $subscription?->plan ?? Plan::find($meta['plan_id'] ?? null);
            $license = $snapshot->license ?? $subscription?->license;

            if (! $plan || ! $license) {
                throw new \RuntimeException('The transaction cannot be fulfilled because its plan or license is missing.');
            }

            /*
             * Lock the licence first, then re-read the transaction. Two
             * different pending checkouts therefore cannot extend the same
             * licence concurrently: the second one sees the superseded status
             * written by the first and refuses to fulfil.
             */
            $license = License::whereKey($license->id)->lockForUpdate()->firstOrFail();
            $transaction = Transaction::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();

            if ($transaction->status === 'completed') {
                return $transaction;
            }

            if ($transaction->status !== 'pending') {
                /*
                 * A provider may still capture a checkout that was already
                 * superseded. Never extend the licence, but flag the money as
                 * awaiting refund so it cannot silently disappear.
                 */
                if ($transaction->status === 'superseded') {
                    $transaction->forceFill([
                        'status' => 'awaiting_refund',
                        'metadata' => array_merge($transaction->metadata ?? [], [
                            'late_payment_reference' => $gatewayReference,
                            'late_payment_at' => now()->toIso8601String(),
                            'late_payment_note' => 'Captured after another checkout fulfilled the license; refund required.',
                        ]),
                    ])->save();
                }

                AuditLogger::log(
                    'payment.ignored',
                    $transaction,
                    'Payment ignored because the transaction is '.$transaction->status.'.'
                );

                return $transaction->fresh(['subscription', 'license']);
            }

            $license->load('customer');

            $transaction->forceFill([
                'status' => 'completed',
                'paid_at' => now(),
                'transaction_reference' => $transaction->transaction_reference ?: $this->keys->newReference(),
                'metadata' => array_merge($transaction->metadata ?? [], $meta, [
                    'gateway_reference' => $gatewayReference,
                ]),
            ])->save();

            $base = $license->expires_at && $license->expires_at->isFuture() ? $license->expires_at : now();
            $lifetime = $plan->billing_interval === 'lifetime';

            if ($lifetime) {
                $license->expires_at = null;
            } else {
                $days = $plan->duration_days ?: (int) $this->settings->get('default_license_duration', 365);
                $license->expires_at = $base->copy()->addDays(max(1, (int) $days));
            }

            $license->plan_id = $plan->id;
            $license->activation_limit = $plan->max_activations;
            $license->status = License::STATUS_ACTIVE;
            $license->starts_at ??= now();
            $license->save();

            if ($subscription) {
                $isRenewal = $subscription->status === 'active';
                $subscription->forceFill([
                    'status' => 'active',
                    'starts_at' => $subscription->starts_at ?? now(),
                    'ends_at' => $lifetime ? null : $license->expires_at,
                    'next_billing_at' => $lifetime ? null : $license->expires_at,
                    'cancelled_at' => null,
                    'gateway_subscription_id' => $meta['gateway_subscription_id'] ?? $subscription->gateway_subscription_id,
                ])->save();

                AuditLogger::licenseEvent(
                    $license,
                    $isRenewal ? 'subscription_renewed' : 'subscription_started',
                    $plan->name.' subscription '.($isRenewal ? 'renewed' : 'started').' ('.$transaction->transaction_reference.')'
                );
            } else {
                AuditLogger::licenseEvent($license, 'payment_completed', 'Payment '.$transaction->transaction_reference.' completed');
            }

            /*
             * A licence must never be extended twice by two pending checkouts.
             * Once a payment is fulfilled, every other pending transaction for
             * the same licence is superseded. If a customer pays a second
             * checkout, complete() refuses to fulfil it and the dashboard can
             * refund it without granting another billing period.
             */
            $superseded = Transaction::where('license_id', $license->id)
                ->where('id', '!=', $transaction->id)
                ->where('status', 'pending')
                ->update(['status' => 'superseded']);

            Subscription::where('license_id', $license->id)
                ->where('id', '!=', $subscription?->id ?? 0)
                ->whereIn('status', ['pending', 'past_due'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            if ($superseded > 0) {
                AuditLogger::log(
                    'payment.superseded_pending',
                    $transaction,
                    $superseded.' older pending checkout(s) superseded after payment.'
                );
            }

            AuditLogger::log('payment.completed', $transaction, 'Payment '.$transaction->transaction_reference.' completed');

            if ($license->customer) {
                $customer = $license->customer;
                $this->notifications->send('payment.successful', $customer->email, [
                    'customer_name' => $customer->name,
                    'amount' => number_format((float) $transaction->amount, 2),
                    'currency' => $transaction->currency,
                    'reference' => $transaction->transaction_reference,
                ]);
                $this->notifications->send('subscription.renewed', $customer->email, [
                    'customer_name' => $customer->name,
                    'plan_name' => $plan->name,
                    'amount' => number_format((float) $transaction->amount, 2),
                    'currency' => $transaction->currency,
                    'reference' => $transaction->transaction_reference,
                    'next_billing' => $subscription?->next_billing_at?->toFormattedDateString() ?? 'Lifetime',
                ]);
            }

            return $transaction->fresh(['subscription', 'license']);
        });
    }

    public function fail(Transaction $transaction, string $reason): Transaction
    {
        return DB::transaction(function () use ($transaction, $reason) {
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($transaction->status !== 'pending') {
                return $transaction;
            }

            $transaction->forceFill([
                'status' => 'failed',
                'metadata' => array_merge($transaction->metadata ?? [], ['failure_reason' => $reason]),
            ])->save();

            if ($transaction->subscription && $transaction->subscription->status === 'pending') {
                $transaction->subscription->forceFill(['status' => 'past_due'])->save();
            }

            if ($transaction->customer) {
                $this->notifications->send('payment.failed', $transaction->customer->email, [
                    'customer_name' => $transaction->customer->name,
                    'amount' => number_format((float) $transaction->amount, 2),
                    'currency' => $transaction->currency,
                    'reference' => $transaction->transaction_reference,
                ]);
            }

            return $transaction->fresh(['subscription', 'license']);
        });
    }

    /**
     * Administrator records an offline payment and grants/extend the plan.
     */
    public function recordManual(User $admin, License $license, Plan $plan, float $amount, string $method, ?string $reference, array $meta = []): Transaction
    {
        return DB::transaction(function () use ($admin, $license, $plan, $amount, $method, $reference, $meta) {
            $subscription = Subscription::create([
                'customer_id' => $license->customer_id,
                'license_id' => $license->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'billing_interval' => $plan->billing_interval,
                'amount' => $amount,
                'currency' => $plan->currency,
                'gateway' => 'manual',
                'starts_at' => now(),
            ]);

            $transaction = Transaction::create([
                'customer_id' => $license->customer_id,
                'subscription_id' => $subscription->id,
                'license_id' => $license->id,
                'amount' => $amount,
                'currency' => $plan->currency,
                'payment_method' => $method,
                'gateway' => 'manual',
                'transaction_reference' => $reference ?: $this->keys->newReference('PAY'),
                'status' => 'pending',
                'metadata' => $meta,
            ]);

            return $this->complete($transaction, 'manual-'.$admin->id, ['recorded_by' => $admin->id]);
        });
    }
}
