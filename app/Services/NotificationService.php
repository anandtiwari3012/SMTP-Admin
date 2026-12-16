<?php

namespace App\Services;

use App\Mail\TemplatedMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function __construct(private readonly SettingsService $settings) {}

    public function defaults(): array
    {
        return [
            'license.generated' => [
                'subject' => 'Your {{product_name}} license key',
                'body' => "Hello {{customer_name}},\n\nA new {{plan_name}} license has been created for you.\n\nLicense key: {{license_key}}\nExpires: {{expires_at}}\nWebsites allowed: {{activation_limit}}\n\nActivate it in WordPress under SMTP & Email Logs → License.",
            ],
            'license.activated' => [
                'subject' => 'License activated on {{site_url}}',
                'body' => "Hello {{customer_name}},\n\nYour license {{license_key_masked}} was activated on {{site_url}}.\nPlan: {{plan_name}}\nExpires: {{expires_at}}",
            ],
            'license.activated_admin' => [
                'subject' => 'New website activated: {{site_url}}',
                'body' => "A website was activated.\n\nSite: {{site_url}}\nCustomer: {{customer_name}}\nPlan: {{plan_name}}",
            ],
            'site.activated' => [
                'subject' => 'Website activated: {{site_url}}',
                'body' => "Hello {{customer_name}},\n\n{{site_url}} is now using your {{plan_name}} license.\n\nExpires: {{expires_at}}",
            ],
            'site.deactivated' => [
                'subject' => 'Website deactivated: {{site_url}}',
                'body' => "Hello {{customer_name}},\n\n{{site_url}} has been deactivated and the activation slot released.\nReason: {{reason}}",
            ],
            'license.expiring' => [
                'subject' => 'Your license expires in {{days_left}} days',
                'body' => "Hello {{customer_name}},\n\nYour {{plan_name}} license {{license_key_masked}} expires on {{expires_at}}.\nContact your license provider to renew it.",
            ],
            'license.expired' => [
                'subject' => 'Your license has expired',
                'body' => "Hello {{customer_name}},\n\nYour {{plan_name}} license expired on {{expires_at}}. Premium features are now restricted.\n\nContact your license provider to renew and restore access.",
            ],
            'license.suspended' => [
                'subject' => 'Your license has been suspended',
                'body' => "Hello {{customer_name}},\n\nYour license {{license_key_masked}} has been suspended.\nReason: {{reason}}",
            ],
            'license.revoked' => [
                'subject' => 'Your license has been revoked',
                'body' => "Hello {{customer_name}},\n\nYour license {{license_key_masked}} has been revoked.\nReason: {{reason}}",
            ],
            'subscription.renewed' => [
                'subject' => 'Subscription renewed',
                'body' => "Hello {{customer_name}},\n\nYour {{plan_name}} subscription was renewed.\nAmount: {{currency}} {{amount}}\nReference: {{reference}}\nNext billing: {{next_billing}}",
            ],
            'payment.successful' => [
                'subject' => 'Payment received — {{reference}}',
                'body' => "Hello {{customer_name}},\n\nWe received your payment of {{currency}} {{amount}}.\nReference: {{reference}}",
            ],
            'payment.failed' => [
                'subject' => 'Payment failed — {{reference}}',
                'body' => "Hello {{customer_name}},\n\nYour payment of {{currency}} {{amount}} could not be completed.\nReference: {{reference}}",
            ],
            'subscription.pending' => [
                'subject' => 'Invoice {{reference}} for your license',
                'body' => "Hello {{customer_name}},\n\nAn invoice has been created for {{plan_name}}.\nAmount: {{currency}} {{amount}}\nReference: {{reference}}\n\nYour license will be activated after payment is confirmed.",
            ],
        ];
    }

    public function template(string $event): array
    {
        $templates = $this->storedTemplates();
        $default = $this->defaults()[$event] ?? [
            'subject' => '{{app_name}} notification',
            'body' => '{{message}}',
        ];

        return array_merge($default, $templates[$event] ?? []);
    }

    public function storedTemplates(): array
    {
        $raw = $this->settings->get('email_templates');

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? $raw : [];
    }

    public function send(string $event, ?string $to, array $data = []): void
    {
        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $template = $this->template($event);
        $data = array_merge([
            'app_name' => $this->settings->get('app_name'),
            'company_name' => $this->settings->get('company_name'),
            'support_email' => $this->settings->get('support_email'),
        ], $data);

        $subject = $this->render((string) $template['subject'], $data);
        $body = $this->render((string) $template['body'], $data);

        try {
            Mail::to($to)->queue(new TemplatedMail(
                $subject,
                $body,
                (string) $this->settings->get('support_email') ?: null
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function notifyAdmins(string $event, array $data = [], ?string $settingKey = null): void
    {
        if ($settingKey !== null && ! $this->settings->bool($settingKey)) {
            return;
        }

        $email = (string) $this->settings->get('admin_notification_email');

        if ($email === '') {
            $email = (string) User::where('role', 'super_admin')->value('email');
        }

        $this->send($event, $email, $data);
    }

    public function render(string $template, array $data): string
    {
        foreach ($data as $key => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $replacement = $value === null || $value === '' ? '—' : (string) $value;
            $template = str_replace(
                ['{{'.$key.'}}', '{{ '.$key.' }}'],
                $replacement,
                $template
            );
        }

        return $template;
    }
}
