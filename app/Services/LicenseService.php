<?php

namespace App\Services;

use App\Models\Activation;
use App\Models\License;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class LicenseService
{
    public function __construct(
        private readonly LicenseKeyService $keys,
        private readonly SiteUrlNormalizer $urls,
        private readonly NotificationService $notifications,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array{ok: bool, code: string, message: string, status: int, data?: array, license?: License, activation?: Activation}
     */
    public function activate(array $input, string $ip, ?string $userAgent = null): array
    {
        try {
            $canonical = $this->urls->normalize((string) $input['site_url']);
        } catch (\InvalidArgumentException $e) {
            return $this->fail('invalid_site_url', $e->getMessage(), 422);
        }

        $result = DB::transaction(function () use ($input, $canonical, $ip, $userAgent) {
            $license = $this->keys->findLicense((string) $input['license_key']);

            if (! $license) {
                return $this->fail('invalid_license', 'This license key is not valid.', 404);
            }

            $license = License::whereKey($license->id)->lockForUpdate()->first();
            $license->load(['customer', 'product', 'plan']);

            $product = $this->resolveProduct((string) $input['product_id']);
            if (! $product) {
                return $this->fail('invalid_product', 'Unknown product.', 422, ['license' => $license]);
            }

            if ((int) $license->product_id !== (int) $product->id) {
                return $this->fail('product_mismatch', 'This license belongs to a different product.', 422, ['license' => $license]);
            }

            if (! $license->hasStarted()) {
                return $this->fail('license_not_started', 'This license is not active yet.', 403, ['license' => $license]);
            }

            if ($license->status === License::STATUS_REVOKED) {
                return $this->fail('license_revoked', 'This license has been revoked.', 403, ['license' => $license]);
            }

            if ($license->status === License::STATUS_SUSPENDED) {
                return $this->fail('license_suspended', 'This license has been suspended.', 403, ['license' => $license]);
            }

            if ($license->isExpired()) {
                $license->syncExpiration();

                return $this->fail('license_expired', 'This license has expired.', 403, ['license' => $license]);
            }

            if (! in_array($license->status, [License::STATUS_UNUSED, License::STATUS_ACTIVE], true)) {
                return $this->fail('license_inactive', 'This license is not available for activation.', 403, ['license' => $license]);
            }

            if ($license->customer && ! $license->customer->isActive()) {
                return $this->fail('customer_suspended', 'The account linked to this license is not active.', 403, ['license' => $license]);
            }

            if ($license->plan && ! $license->plan->isActive()) {
                return $this->fail('plan_inactive', 'The plan for this license is no longer available.', 403, ['license' => $license]);
            }

            $limit = $license->activationLimit();
            $siteHash = $this->urls->hash($canonical);
            $existing = Activation::where('license_id', $license->id)
                ->where('site_url_hash', $siteHash)
                ->first();

            if ($existing && $existing->status === Activation::STATUS_BLOCKED) {
                return $this->fail('site_blocked', 'This website has been blocked by the license administrator.', 403, [
                    'license' => $license,
                    'activation' => $existing,
                ]);
            }

            $activeCount = Activation::where('license_id', $license->id)
                ->where('status', Activation::STATUS_ACTIVE)
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
                ->count();

            if ($limit !== null && $activeCount >= $limit) {
                return $this->fail('activation_limit_reached', "This license allows {$limit} activated website(s). Deactivate another site or upgrade the plan.", 409, [
                    'license' => $license,
                    'activation' => $existing,
                ]);
            }

            $token = $this->keys->generateActivationToken();
            $isNew = false;

            if ($existing) {
                $existing->fill([
                    'site_url' => $this->urls->canonicalUrl($canonical),
                    'site_name' => $this->clean($input['site_name'] ?? null, 190),
                    'status' => Activation::STATUS_ACTIVE,
                    'activation_token_hash' => $this->keys->hashActivationToken($token),
                    'environment' => $this->environment($input['environment'] ?? null),
                    'wordpress_version' => $this->clean($input['wordpress_version'] ?? null, 32),
                    'plugin_version' => $this->clean($input['plugin_version'] ?? null, 32),
                    'php_version' => $this->clean($input['php_version'] ?? null, 32),
                    'ip_address' => $ip,
                    'user_agent' => $this->clean($userAgent, 1000),
                    'last_verified_at' => now(),
                    'deactivated_at' => null,
                ]);
                $existing->save();
                $activation = $existing;
            } else {
                $isNew = true;
                $activation = Activation::create([
                    'license_id' => $license->id,
                    'site_url' => $this->urls->canonicalUrl($canonical),
                    'site_url_hash' => $siteHash,
                    'site_name' => $this->clean($input['site_name'] ?? null, 190),
                    'activation_token_hash' => $this->keys->hashActivationToken($token),
                    'status' => Activation::STATUS_ACTIVE,
                    'environment' => $this->environment($input['environment'] ?? null),
                    'wordpress_version' => $this->clean($input['wordpress_version'] ?? null, 32),
                    'plugin_version' => $this->clean($input['plugin_version'] ?? null, 32),
                    'php_version' => $this->clean($input['php_version'] ?? null, 32),
                    'ip_address' => $ip,
                    'user_agent' => $this->clean($userAgent, 1000),
                    'activated_at' => now(),
                    'last_verified_at' => now(),
                ]);
            }

            if ($license->status === License::STATUS_UNUSED) {
                $license->status = License::STATUS_ACTIVE;
                $license->starts_at ??= now();
                $license->save();
            }

            AuditLogger::licenseEvent(
                $license,
                $isNew ? 'activated' : 'reactivated',
                ($isNew ? 'Website activated: ' : 'Website re-activated: ').$activation->site_url,
                $activation,
                ['ip' => $ip, 'environment' => $activation->environment]
            );

            $this->notifyActivation($license, $activation);

            return [
                'ok' => true,
                'code' => 'activated',
                'message' => 'License activated successfully.',
                'status' => 200,
                'license' => $license->fresh(['customer', 'product', 'plan']),
                'activation' => $activation->fresh(),
                'data' => $this->licensePayload($license, $activation, $token),
            ];
        });

        return $result;
    }

    /**
     * @return array{ok: bool, code: string, message: string, status: int, data?: array, license?: License, activation?: Activation}
     */
    public function verify(array $input, string $ip, ?string $userAgent = null, bool $touch = true): array
    {
        $site = $this->parseSite((string) $input['site_url']);
        if ($site === null) {
            return $this->fail('invalid_site_url', 'A valid site URL is required.', 422);
        }

        $license = $this->keys->findLicense((string) $input['license_key']);
        if (! $license) {
            return $this->fail('invalid_license', 'This license key is not valid.', 404);
        }

        $product = $this->resolveProduct((string) $input['product_id']);
        if (! $product || (int) $license->product_id !== (int) $product->id) {
            return $this->fail('product_mismatch', 'This license does not belong to the requested product.', 422, ['license' => $license]);
        }

        if ($license->status === License::STATUS_REVOKED) {
            return $this->fail('license_revoked', 'This license has been revoked.', 403, ['license' => $license]);
        }

        if ($license->status === License::STATUS_SUSPENDED) {
            return $this->fail('license_suspended', 'This license has been suspended.', 403, ['license' => $license]);
        }

        if ($license->isExpired()) {
            $license->syncExpiration();

            return $this->fail('license_expired', 'This license has expired.', 403, ['license' => $license]);
        }

        if ($license->status === License::STATUS_UNUSED) {
            return $this->fail('license_not_activated', 'This license has not been activated on a website yet.', 403, ['license' => $license]);
        }

        if ($license->status !== License::STATUS_ACTIVE) {
            return $this->fail('license_inactive', 'This license is inactive.', 403, ['license' => $license]);
        }

        if ($license->customer && ! $license->customer->isActive()) {
            return $this->fail('customer_suspended', 'The account linked to this license is not active.', 403, ['license' => $license]);
        }

        $siteHash = $this->urls->hash($site);
        $activation = Activation::where('license_id', $license->id)
            ->where('site_url_hash', $siteHash)
            ->first();

        if (! $activation) {
            return $this->fail('site_not_activated', 'This website is not activated on the license.', 403, ['license' => $license]);
        }

        if ($activation->status === Activation::STATUS_BLOCKED) {
            return $this->fail('site_blocked', 'This website has been blocked by the license administrator.', 403, ['license' => $license, 'activation' => $activation]);
        }

        if ($activation->status !== Activation::STATUS_ACTIVE) {
            return $this->fail(
                $activation->status === Activation::STATUS_REMOVED ? 'site_removed' : 'site_deactivated',
                'This website activation is no longer valid. Activate the license again to continue.',
                403,
                ['license' => $license, 'activation' => $activation]
            );
        }

        if (! $this->tokenMatches((string) ($input['activation_token'] ?? ''), $activation)) {
            return $this->fail('invalid_activation_token', 'The activation token is invalid for this website.', 403, [
                'license' => $license,
                'activation' => $activation,
            ]);
        }

        if ($touch) {
            $activation->forceFill([
                'last_verified_at' => now(),
                'wordpress_version' => $this->clean($input['wordpress_version'] ?? $activation->wordpress_version, 32),
                'plugin_version' => $this->clean($input['plugin_version'] ?? $activation->plugin_version, 32),
                'php_version' => $this->clean($input['php_version'] ?? $activation->php_version, 32),
                'ip_address' => $ip,
                'user_agent' => $this->clean($userAgent, 1000) ?: $activation->user_agent,
            ])->save();
        }

        return [
            'ok' => true,
            'code' => 'valid',
            'message' => 'License is valid.',
            'status' => 200,
            'license' => $license->fresh(['customer', 'product', 'plan']),
            'activation' => $activation->fresh(),
            'data' => $this->licensePayload($license->fresh(['customer', 'product', 'plan']), $activation->fresh()),
        ];
    }

    /**
     * @return array{ok: bool, code: string, message: string, status: int, data?: array, license?: License, activation?: Activation}
     */
    public function licenseInfo(array $input, string $ip): array
    {
        return $this->verify($input, $ip, null, false);
    }

    /**
     * Validates licence ownership for a checkout without blocking renewals of
     * expired licences. Revoked and suspended licences can never self-renew.
     *
     * @return array{ok: bool, code: string, message: string, status: int, license?: License, activation?: Activation}
     */
    public function checkoutContext(array $input): array
    {
        $site = $this->parseSite((string) ($input['site_url'] ?? ''));
        if ($site === null) {
            return $this->fail('invalid_site_url', 'A valid site URL is required.', 422);
        }

        $license = $this->keys->findLicense((string) ($input['license_key'] ?? ''));
        if (! $license) {
            return $this->fail('invalid_license', 'This license key is not valid.', 404);
        }

        $license->load(['customer', 'product', 'plan']);

        $product = $this->resolveProduct((string) ($input['product_id'] ?? ''));
        if (! $product || (int) $license->product_id !== (int) $product->id) {
            return $this->fail('product_mismatch', 'This license does not belong to the requested product.', 422, ['license' => $license]);
        }

        if ($license->status === License::STATUS_REVOKED) {
            return $this->fail('license_revoked', 'This license has been revoked.', 403, ['license' => $license]);
        }

        if ($license->status === License::STATUS_SUSPENDED) {
            return $this->fail('license_suspended', 'This license has been suspended.', 403, ['license' => $license]);
        }

        if ($license->customer && ! $license->customer->isActive()) {
            return $this->fail('customer_suspended', 'The account linked to this license is not active.', 403, ['license' => $license]);
        }

        $activation = Activation::where('license_id', $license->id)
            ->where('site_url_hash', $this->urls->hash($site))
            ->first();

        if (! $activation || $activation->status !== Activation::STATUS_ACTIVE) {
            return $this->fail('site_not_activated', 'This website is not active on the license.', 403, ['license' => $license]);
        }

        if (! $this->tokenMatches((string) ($input['activation_token'] ?? ''), $activation)) {
            return $this->fail('invalid_activation_token', 'The activation token is invalid for this website.', 403, [
                'license' => $license,
                'activation' => $activation,
            ]);
        }

        return [
            'ok' => true,
            'code' => 'checkout_allowed',
            'message' => 'Licence ownership verified.',
            'status' => 200,
            'license' => $license,
            'activation' => $activation,
        ];
    }

    /**
     * @return array{ok: bool, code: string, message: string, status: int, data?: array, license?: License, activation?: Activation}
     */
    public function deactivate(array $input, string $ip): array
    {
        $site = $this->parseSite((string) $input['site_url']);
        if ($site === null) {
            return $this->fail('invalid_site_url', 'A valid site URL is required.', 422);
        }

        $license = $this->keys->findLicense((string) $input['license_key']);
        if (! $license) {
            return $this->fail('invalid_license', 'This license key is not valid.', 404);
        }

        $activation = Activation::where('license_id', $license->id)
            ->where('site_url_hash', $this->urls->hash($site))
            ->first();

        if (! $activation) {
            return $this->fail('site_not_activated', 'This website is not activated on the license.', 404, ['license' => $license]);
        }

        if (! $this->tokenMatches((string) ($input['activation_token'] ?? ''), $activation)) {
            return $this->fail('invalid_activation_token', 'The activation token is invalid for this website.', 403, [
                'license' => $license,
                'activation' => $activation,
            ]);
        }

        if ($activation->status !== Activation::STATUS_ACTIVE) {
            return $this->fail('site_deactivated', 'This website is already deactivated.', 409, [
                'license' => $license,
                'activation' => $activation,
            ]);
        }

        $activation->forceFill([
            'status' => Activation::STATUS_DEACTIVATED,
            'deactivated_at' => now(),
            'activation_token_hash' => $this->keys->hashActivationToken($this->keys->generateActivationToken()),
        ])->save();

        AuditLogger::licenseEvent($license, 'deactivated', 'Website deactivated: '.$activation->site_url, $activation, [
            'ip' => $ip,
            'by' => 'client',
        ]);

        if ($license->customer) {
            $this->notifications->send('site.deactivated', $license->customer->email, [
                'customer_name' => $license->customer->name,
                'site_url' => $activation->site_url,
                'reason' => 'Deactivated from the WordPress site.',
                'license_key_masked' => $license->maskedKey(),
            ]);
        }

        return [
            'ok' => true,
            'code' => 'deactivated',
            'message' => 'Website deactivated successfully. The activation slot has been released.',
            'status' => 200,
            'license' => $license,
            'activation' => $activation,
            'data' => [
                'site_url' => $activation->site_url,
                'status' => $activation->status,
                'remaining_activations' => $license->remainingActivations(),
                'server_time' => now()->toIso8601String(),
            ],
        ];
    }

    public function licensePayload(License $license, Activation $activation, ?string $token = null): array
    {
        $limit = $license->activationLimit();
        $active = $license->activeActivations()->count();

        return [
            'license' => [
                'status' => $license->status,
                'plan' => $license->plan ? [
                    'name' => $license->plan->name,
                    'slug' => $license->plan->slug,
                    'billing_interval' => $license->plan->billing_interval,
                    'price' => (float) $license->plan->price,
                    'currency' => $license->plan->currency,
                    'duration_days' => $license->plan->duration_days,
                    'features' => $license->features(),
                ] : null,
                'product' => [
                    'name' => $license->product->name,
                    'identifier' => $license->product->product_identifier,
                ],
                'customer' => $license->customer ? [
                    'name' => $license->customer->name,
                    'email' => $license->customer->email,
                ] : null,
                'activation_limit' => $limit,
                'activated_websites' => $active,
                'remaining_activations' => $limit === null ? null : max(0, $limit - $active),
                'starts_at' => $license->starts_at?->toIso8601String(),
                'expires_at' => $license->expires_at?->toIso8601String(),
                'features' => $license->features(),
            ],
            'site' => [
                'url' => $activation->site_url,
                'name' => $activation->site_name,
                'status' => $activation->status,
                'environment' => $activation->environment,
                'activated_at' => $activation->activated_at?->toIso8601String(),
                'last_verified_at' => $activation->last_verified_at?->toIso8601String(),
                'activation_token' => $token,
            ],
            'verification' => [
                'grace_period_hours' => $this->settings->int('default_grace_period', 72),
                'verify_interval_hours' => $this->settings->int('verification_interval', 24),
                'next_verify_after' => $this->settings->int('verification_interval', 24) * 3600,
            ],
            'server_time' => now()->toIso8601String(),
        ];
    }

    private function resolveProduct(string $identifier): ?Product
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        return Product::where('product_identifier', $identifier)
            ->orWhere('slug', $identifier)
            ->when(ctype_digit($identifier), fn ($q) => $q->orWhere('id', (int) $identifier))
            ->first();
    }

    private function parseSite(string $url): ?string
    {
        try {
            return $this->urls->normalize($url);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function tokenMatches(string $token, Activation $activation): bool
    {
        if ($token === '' || strlen($token) > 256) {
            return false;
        }

        return hash_equals($activation->activation_token_hash, $this->keys->hashActivationToken($token));
    }

    private function notifyActivation(License $license, Activation $activation): void
    {
        if (! $license->customer) {
            return;
        }

        $data = [
            'customer_name' => $license->customer->name,
            'site_url' => $activation->site_url,
            'plan_name' => $license->plan?->name ?? 'License',
            'expires_at' => $license->expires_at?->toFormattedDateString() ?? 'Lifetime',
            'license_key_masked' => $license->maskedKey(),
            'activation_limit' => $license->activationLimit() ?? 'Unlimited',
        ];

        $this->notifications->send('license.activated', $license->customer->email, $data);
        $this->notifications->notifyAdmins('license.activated_admin', $data, 'notify_admin_on_activation');
    }

    private function environment(?string $value): string
    {
        $value = strtolower(trim((string) $value));

        return in_array($value, ['production', 'staging', 'development', 'local'], true) ? $value : 'production';
    }

    private function clean(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(strip_tags($value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * @return array{ok: false, code: string, message: string, status: int, license?: License, activation?: Activation, data?: array}
     */
    private function fail(string $code, string $message, int $status, array $extra = []): array
    {
        return array_merge([
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'status' => $status,
        ], $extra);
    }
}
