<?php

namespace App\Console\Commands;

use App\Models\License;
use App\Models\Subscription;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Console\Command;

class ExpireLicenses extends Command
{
    protected $signature = 'licenses:expire';

    protected $description = 'Mark expired licenses and subscriptions, and notify customers';

    public function handle(NotificationService $notifications, SettingsService $settings): int
    {
        $expired = 0;

        License::with(['customer', 'plan'])
            ->where('status', License::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(200, function ($licenses) use ($notifications, &$expired) {
                foreach ($licenses as $license) {
                    $license->status = License::STATUS_EXPIRED;
                    $license->save();

                    AuditLogger::licenseEvent($license, 'expired', 'License expired automatically');
                    $expired++;

                    if ($license->customer) {
                        $notifications->send('license.expired', $license->customer->email, [
                            'customer_name' => $license->customer->name,
                            'plan_name' => $license->plan?->name ?? 'License',
                            'expires_at' => $license->expires_at?->toFormattedDateString(),
                            'license_key_masked' => $license->maskedKey(),
                        ]);
                    }
                }
            });

        $subscriptions = Subscription::whereIn('status', ['active', 'past_due'])
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->get();

        foreach ($subscriptions as $subscription) {
            $subscription->status = 'expired';
            $subscription->save();

            if ($settings->bool('auto_suspend_on_subscription_expiry') && $subscription->license) {
                $subscription->license->forceFill(['status' => License::STATUS_SUSPENDED])->save();
                AuditLogger::licenseEvent($subscription->license, 'license_suspended', 'Subscription expired');
            }
        }

        $this->info("Expired {$expired} license(s); processed {$subscriptions->count()} subscription(s).");

        return self::SUCCESS;
    }
}
