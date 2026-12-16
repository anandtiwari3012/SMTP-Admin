<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@licensevault.test');
        $password = env('ADMIN_PASSWORD', 'ChangeMe!2026#');

        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => env('ADMIN_NAME', 'License Administrator'),
                'password' => Hash::make($password),
                'role' => User::ROLE_SUPER_ADMIN,
                'status' => 'active',
            ]
        );

        $product = Product::firstOrCreate(
            ['product_identifier' => 'professional-smtp-email-logs'],
            [
                'name' => 'Professional SMTP & Email Logs',
                'slug' => 'professional-smtp-email-logs',
                'description' => 'SMTP, delivery diagnostics and email logging for WordPress.',
                'status' => 'active',
            ]
        );

        $plans = [
            [
                'name' => 'Free',
                'slug' => 'free',
                'price' => 0,
                'billing_interval' => 'lifetime',
                'duration_days' => null,
                'max_activations' => 1,
                'trial_days' => 0,
                'features' => ['email_logs'],
                'sort_order' => 1,
            ],
            [
                'name' => 'Single Site',
                'slug' => 'single-site',
                'price' => 29,
                'billing_interval' => 'yearly',
                'duration_days' => 365,
                'max_activations' => 1,
                'trial_days' => 14,
                'features' => ['premium_smtp', 'email_logs', 'analytics'],
                'sort_order' => 2,
            ],
            [
                'name' => 'Business',
                'slug' => 'business',
                'price' => 79,
                'billing_interval' => 'yearly',
                'duration_days' => 365,
                'max_activations' => 5,
                'trial_days' => 14,
                'features' => ['premium_smtp', 'email_logs', 'analytics', 'email_resend', 'export', 'oauth'],
                'sort_order' => 3,
            ],
            [
                'name' => 'Agency',
                'slug' => 'agency',
                'price' => 199,
                'billing_interval' => 'yearly',
                'duration_days' => 365,
                'max_activations' => 25,
                'trial_days' => 14,
                'features' => ['premium_smtp', 'email_logs', 'analytics', 'email_resend', 'export', 'oauth', 'priority_support'],
                'sort_order' => 4,
            ],
            [
                'name' => 'Unlimited',
                'slug' => 'unlimited',
                'price' => 399,
                'billing_interval' => 'yearly',
                'duration_days' => 365,
                'max_activations' => null,
                'trial_days' => 14,
                'features' => ['premium_smtp', 'email_logs', 'analytics', 'email_resend', 'export', 'oauth', 'priority_support', 'api_access'],
                'sort_order' => 5,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::firstOrCreate(
                ['slug' => $plan['slug']],
                array_merge($plan, [
                    'product_id' => $product->id,
                    'currency' => 'USD',
                    'status' => 'active',
                ])
            );
        }
    }
}
