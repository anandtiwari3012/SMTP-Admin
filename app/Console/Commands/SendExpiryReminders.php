<?php

namespace App\Console\Commands;

use App\Models\License;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Console\Command;

class SendExpiryReminders extends Command
{
    protected $signature = 'licenses:remind';

    protected $description = 'Email customers whose licenses are approaching expiration';

    public function handle(SettingsService $settings, NotificationService $notifications): int
    {
        $days = collect(explode(',', (string) $settings->get('expiry_reminder_days', '30,7,1')))
            ->map(fn ($day) => (int) trim($day))
            ->filter(fn ($day) => $day > 0)
            ->unique()
            ->sortDesc();

        $sent = 0;

        foreach ($days as $daysLeft) {
            $licenses = License::with(['customer', 'plan'])
                ->where('status', License::STATUS_ACTIVE)
                ->whereNotNull('expires_at')
                ->whereBetween('expires_at', [
                    now()->addDays($daysLeft)->startOfDay(),
                    now()->addDays($daysLeft)->endOfDay(),
                ])
                ->where(function ($query) {
                    $query->whereNull('last_reminder_at')
                        ->orWhere('last_reminder_at', '<', now()->subDay());
                })
                ->get();

            foreach ($licenses as $license) {
                if (! $license->customer) {
                    continue;
                }

                $notifications->send('license.expiring', $license->customer->email, [
                    'customer_name' => $license->customer->name,
                    'plan_name' => $license->plan?->name ?? 'License',
                    'license_key_masked' => $license->maskedKey(),
                    'expires_at' => $license->expires_at?->toFormattedDateString(),
                    'days_left' => $daysLeft,
                ]);

                $license->forceFill(['last_reminder_at' => now()])->save();
                $sent++;
            }
        }

        $this->info("Queued {$sent} expiry reminder(s).");

        return self::SUCCESS;
    }
}
