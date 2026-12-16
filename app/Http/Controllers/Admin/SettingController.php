<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TemplatedMail;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function index()
    {
        $values = $this->settings->all();
        $templates = $this->notifications->storedTemplates();
        $defaults = $this->notifications->defaults();

        $secrets = [
            'stripe_secret_key' => $this->settings->secret('stripe_secret_key') !== '',
            'stripe_webhook_secret' => $this->settings->secret('stripe_webhook_secret') !== '',
            'paypal_client_id' => $this->settings->secret('paypal_client_id') !== '',
            'paypal_secret' => $this->settings->secret('paypal_secret') !== '',
            'paypal_webhook_id' => $this->settings->secret('paypal_webhook_id') !== '',
            'woocommerce_checkout_url' => $this->settings->secret('woocommerce_checkout_url') !== '',
            'woocommerce_product_id' => $this->settings->secret('woocommerce_product_id') !== '',
            'woocommerce_webhook_secret' => $this->settings->secret('woocommerce_webhook_secret') !== '',
            'paypal_mode' => $this->settings->secret('paypal_mode'),
        ];

        return view('admin.settings.index', compact('values', 'templates', 'defaults', 'secrets'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:120'],
            'company_name' => ['required', 'string', 'max:120'],
            'api_base_url' => ['required', 'url', 'max:255'],
            'support_email' => ['required', 'email', 'max:190'],
            'admin_notification_email' => ['nullable', 'email', 'max:190'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'timezone' => ['required', 'timezone'],
            'default_license_duration' => ['required', 'integer', 'min:1', 'max:36500'],
            'default_activation_limit' => ['required', 'integer', 'min:1', 'max:100000'],
            'default_grace_period' => ['required', 'integer', 'min:0', 'max:720'],
            'verification_interval' => ['required', 'integer', 'min:1', 'max:168'],
            'api_rate_limit' => ['required', 'integer', 'min:10', 'max:10000'],
            'expiry_reminder_days' => ['required', 'string', 'max:60', 'regex:/^[0-9, ]+$/'],
            'notify_admin_on_activation' => ['nullable', 'boolean'],
            'notify_admin_on_deactivation' => ['nullable', 'boolean'],
            'auto_suspend_on_subscription_expiry' => ['nullable', 'boolean'],
            'templates' => ['nullable', 'array'],
            'templates.*.subject' => ['nullable', 'string', 'max:190'],
            'templates.*.body' => ['nullable', 'string', 'max:5000'],
            'paypal_mode' => ['nullable', Rule::in(['sandbox', 'live'])],
            'stripe_secret_key' => ['nullable', 'string', 'max:255'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255'],
            'paypal_client_id' => ['nullable', 'string', 'max:255'],
            'paypal_secret' => ['nullable', 'string', 'max:255'],
            'paypal_webhook_id' => ['nullable', 'string', 'max:255'],
            'woocommerce_checkout_url' => ['nullable', 'url', 'max:255'],
            'woocommerce_product_id' => ['nullable', 'string', 'max:64'],
            'woocommerce_webhook_secret' => ['nullable', 'string', 'max:255'],
            'clear_secrets' => ['nullable', 'array'],
            'clear_secrets.*' => ['string'],
        ]);

        $general = collect($data)->except(['templates', 'stripe_secret_key', 'stripe_webhook_secret', 'paypal_client_id', 'paypal_secret', 'paypal_webhook_id', 'woocommerce_checkout_url', 'woocommerce_product_id', 'woocommerce_webhook_secret', 'paypal_mode', 'clear_secrets'])->all();

        $general['currency'] = strtoupper($general['currency']);
        $general['notify_admin_on_activation'] = $request->boolean('notify_admin_on_activation') ? '1' : '0';
        $general['notify_admin_on_deactivation'] = $request->boolean('notify_admin_on_deactivation') ? '1' : '0';
        $general['auto_suspend_on_subscription_expiry'] = $request->boolean('auto_suspend_on_subscription_expiry') ? '1' : '0';

        $this->settings->setMany($general);

        if (! empty($data['templates'])) {
            $templates = [];
            foreach ($data['templates'] as $event => $template) {
                if (! is_array($template)) {
                    continue;
                }
                $templates[$event] = [
                    'subject' => trim((string) ($template['subject'] ?? '')),
                    'body' => trim((string) ($template['body'] ?? '')),
                ];
            }
            $this->settings->set('email_templates', json_encode($templates));
        }

        $secretFields = [
            'stripe_secret_key', 'stripe_webhook_secret', 'paypal_client_id', 'paypal_secret',
            'paypal_webhook_id', 'woocommerce_checkout_url', 'woocommerce_product_id', 'woocommerce_webhook_secret', 'paypal_mode',
        ];

        foreach ($secretFields as $field) {
            if ($request->filled($field)) {
                $this->settings->set($field, (string) $request->input($field), true);
            }
        }

        foreach ((array) $request->input('clear_secrets', []) as $field) {
            if (in_array($field, $secretFields, true)) {
                Setting::forget($field);
            }
        }

        $this->settings->setMany([]);
        AuditLogger::log('settings.updated', null, 'Updated application settings');

        return back()->with('success', 'Settings saved.');
    }

    public function testEmail(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        Mail::to($data['email'])->queue(new TemplatedMail(
            'Test email from '.$this->settings->get('app_name'),
            "This is a test notification from your license management platform.\n\nIf you received it, email delivery is working."
        ));

        return back()->with('success', 'Test email queued for '.$data['email'].'. Make sure a queue worker is running.');
    }
}
