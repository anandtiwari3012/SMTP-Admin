<?php

namespace App\Services\Payments;

use App\Models\License;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;

class SubscriptionService
{
    public function extend(Subscription $subscription, int $days, User $admin): Subscription
    {
        if ($days < 1) {
            throw new \RuntimeException('Extension must be at least one day.');
        }

        $base = $subscription->ends_at && $subscription->ends_at->isFuture() ? $subscription->ends_at : now();
        $subscription->ends_at = $base->copy()->addDays($days);
        $subscription->next_billing_at = $subscription->ends_at;
        $subscription->status = 'active';
        $subscription->save();

        if ($subscription->license) {
            $license = $subscription->license;
            $licenseBase = $license->expires_at && $license->expires_at->isFuture() ? $license->expires_at : now();
            $license->expires_at = $licenseBase->copy()->addDays($days);
            if ($license->status === License::STATUS_EXPIRED) {
                $license->status = License::STATUS_ACTIVE;
            }
            $license->save();
            AuditLogger::licenseEvent($license, 'subscription_extended', 'Subscription extended by '.$days.' days');
        }

        AuditLogger::log('subscription.extended', $subscription, 'Extended by '.$days.' days', $admin->id);

        return $subscription;
    }

    public function cancel(Subscription $subscription, User $admin, bool $immediately = false): Subscription
    {
        $subscription->status = 'cancelled';
        $subscription->cancelled_at = now();

        if ($immediately) {
            $subscription->ends_at = now();
            $subscription->next_billing_at = null;
        }

        $subscription->save();

        if ($immediately && $subscription->license) {
            $subscription->license->forceFill([
                'status' => License::STATUS_SUSPENDED,
                'expires_at' => now(),
            ])->save();
            AuditLogger::licenseEvent($subscription->license, 'license_suspended', 'Subscription cancelled immediately');
        }

        AuditLogger::log('subscription.cancelled', $subscription, $immediately ? 'Cancelled immediately' : 'Cancelled at period end', $admin->id);

        return $subscription;
    }

    public function suspend(Subscription $subscription, User $admin, bool $suspend): Subscription
    {
        $subscription->status = $suspend ? 'suspended' : 'active';
        $subscription->save();

        AuditLogger::log($suspend ? 'subscription.suspended' : 'subscription.reactivated', $subscription, null, $admin->id);

        return $subscription;
    }

    public function changePlan(Subscription $subscription, Plan $plan, User $admin): Subscription
    {
        if ((int) $plan->product_id !== (int) $subscription->plan->product_id) {
            throw new \RuntimeException('The plan belongs to a different product.');
        }

        $license = $subscription->license;
        if ($license) {
            $active = $license->activeActivations()->count();
            if ($plan->max_activations !== null && $active > $plan->max_activations) {
                throw new \RuntimeException('The license has more active websites than the selected plan allows.');
            }
            $license->plan_id = $plan->id;
            $license->activation_limit = $plan->max_activations;
            $license->save();
            AuditLogger::licenseEvent($license, 'plan_changed', 'Subscription plan changed to '.$plan->name);
        }

        $subscription->plan_id = $plan->id;
        $subscription->amount = $plan->price;
        $subscription->billing_interval = $plan->billing_interval;
        $subscription->save();

        AuditLogger::log('subscription.plan_changed', $subscription, 'Changed to '.$plan->name, $admin->id);

        return $subscription;
    }
}
