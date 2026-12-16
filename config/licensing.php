<?php

return [
    /*
    |--------------------------------------------------------------------------
    | License key generation
    |--------------------------------------------------------------------------
    | Keys are never stored in plain text. Only an HMAC-SHA256 digest using the
    | application pepper is persisted. Changing the pepper invalidates every
    | existing key, so keep it backed up with the database.
    */
    'key' => [
        'prefix' => env('LICENSE_KEY_PREFIX', 'SMTPX'),
        'groups' => (int) env('LICENSE_KEY_GROUPS', 4),
        'group_length' => (int) env('LICENSE_KEY_GROUP_LENGTH', 4),
        'pepper' => env('LICENSE_KEY_PEPPER', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | API response signing (Ed25519)
    |--------------------------------------------------------------------------
    | Responses are signed with the private key. The public key is embedded in
    | the WordPress client so it can verify every response without sharing a
    | secret. Generate with: php artisan license:keys
    */
    'signing' => [
        'private_key' => env('LICENSE_SIGNING_PRIVATE_KEY', ''),
        'public_key' => env('LICENSE_SIGNING_PUBLIC_KEY', ''),
    ],

    'api' => [
        'prefix' => env('LICENSE_API_PREFIX', 'saas-license/v1'),
        'timestamp_tolerance' => (int) env('LICENSE_API_TIMESTAMP_TOLERANCE', 300),
        'nonce_ttl' => (int) env('LICENSE_API_NONCE_TTL', 900),
        'rate_limit_per_minute' => (int) env('LICENSE_API_RATE_LIMIT', 60),
    ],

    'defaults' => [
        'currency' => env('LICENSE_DEFAULT_CURRENCY', 'USD'),
        'duration_days' => (int) env('LICENSE_DEFAULT_DURATION_DAYS', 365),
        'activation_limit' => (int) env('LICENSE_DEFAULT_ACTIVATION_LIMIT', 1),
        'grace_period_hours' => (int) env('LICENSE_DEFAULT_GRACE_HOURS', 72),
        'verify_interval_hours' => (int) env('LICENSE_DEFAULT_VERIFY_HOURS', 24),
    ],
];
