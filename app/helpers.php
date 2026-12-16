<?php

use App\Services\SettingsService;
use Illuminate\Support\Carbon;

if (! function_exists('app_settings')) {
    function app_settings(): SettingsService
    {
        return app(SettingsService::class);
    }
}

if (! function_exists('format_money')) {
    function format_money(mixed $amount, ?string $currency = null): string
    {
        $currency = strtoupper($currency ?: (string) app_settings()->get('currency', 'USD'));

        return $currency.' '.number_format((float) $amount, 2);
    }
}

if (! function_exists('app_timezone')) {
    function app_timezone(): string
    {
        return (string) app_settings()->get('timezone', 'UTC');
    }
}

if (! function_exists('tz_date')) {
    function tz_date(mixed $date, string $format = 'M j, Y H:i'): string
    {
        if (! $date) {
            return '—';
        }

        try {
            return Carbon::parse($date)->timezone(app_timezone())->format($format);
        } catch (Throwable) {
            return '—';
        }
    }
}

if (! function_exists('status_badge_class')) {
    function status_badge_class(string $status): string
    {
        return match ($status) {
            'active', 'completed', 'valid' => 'success',
            'unused', 'deactivated', 'cancelled', 'read_only', 'superseded' => 'secondary',
            'expired', 'pending', 'past_due', 'warning', 'awaiting_refund' => 'warning',
            'suspended', 'removed' => 'info',
            'revoked', 'blocked', 'failed' => 'danger',
            default => 'secondary',
        };
    }
}

if (! function_exists('feature_label')) {
    function feature_label(string $feature): string
    {
        $labels = [
            'premium_smtp' => 'Premium SMTP',
            'email_logs' => 'Email logging',
            'analytics' => 'Analytics',
            'email_resend' => 'Resend emails',
            'export' => 'Export logs',
            'oauth' => 'OAuth providers',
            'priority_support' => 'Priority support',
            'api_access' => 'API access',
        ];

        return $labels[$feature] ?? ucwords(str_replace(['_', '-'], ' ', $feature));
    }
}
