<?php

namespace App\Services;

use App\Models\Setting;

class SettingsService
{
    private static ?array $cache = null;

    public function defaults(): array
    {
        return [
            'app_name' => config('app.name', 'LicenseVault'),
            'company_name' => config('app.name', 'LicenseVault'),
            'api_base_url' => config('app.url').'/api/'.config('licensing.api.prefix'),
            'support_email' => 'support@example.com',
            'admin_notification_email' => '',
            'currency' => config('licensing.defaults.currency', 'USD'),
            'timezone' => 'UTC',
            'default_license_duration' => config('licensing.defaults.duration_days', 365),
            'default_activation_limit' => config('licensing.defaults.activation_limit', 1),
            'default_grace_period' => config('licensing.defaults.grace_period_hours', 72),
            'verification_interval' => config('licensing.defaults.verify_interval_hours', 24),
            'api_rate_limit' => config('licensing.api.rate_limit_per_minute', 60),
            'auto_suspend_on_subscription_expiry' => '0',
            'notify_admin_on_activation' => '1',
            'notify_admin_on_deactivation' => '1',
            'expiry_reminder_days' => '30,7,1',
        ];
    }

    public function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $stored = [];
        try {
            foreach (Setting::all() as $setting) {
                if ($setting->encrypted) {
                    continue;
                }
                $stored[$setting->key] = $setting->value;
            }
        } catch (\Throwable) {
            $stored = [];
        }

        return self::$cache = array_merge($this->defaults(), $stored);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key): bool
    {
        return filter_var($this->get($key, '0'), FILTER_VALIDATE_BOOL);
    }

    public function set(string $key, mixed $value, bool $encrypted = false): void
    {
        Setting::put($key, $value, $encrypted);
        self::$cache = null;
    }

    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::put($key, is_scalar($value) || $value === null ? $value : json_encode($value));
        }

        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * Secret values used by payment gateways and webhooks.
     */
    public function secret(string $key): string
    {
        return (string) Setting::get($key, '');
    }
}
