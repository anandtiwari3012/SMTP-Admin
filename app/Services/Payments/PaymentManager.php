<?php

namespace App\Services\Payments;

use App\Services\SettingsService;

class PaymentManager
{
    /** @var array<string, PaymentGateway>|null */
    private ?array $gateways = null;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return array<string, PaymentGateway>
     */
    public function gateways(): array
    {
        if ($this->gateways !== null) {
            return $this->gateways;
        }

        return $this->gateways = [
            'manual' => app(ManualGateway::class),
            'stripe' => app(StripeGateway::class),
            'paypal' => app(PayPalGateway::class),
            'woocommerce' => app(WooCommerceGateway::class),
        ];
    }

    public function gateway(string $key): ?PaymentGateway
    {
        return $this->gateways()[$key] ?? null;
    }

    /**
     * Gateways available to the WordPress client.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function available(): array
    {
        $out = [];
        foreach ($this->gateways() as $gateway) {
            if ($gateway->isConfigured()) {
                $out[] = ['key' => $gateway->key(), 'label' => $gateway->label()];
            }
        }

        return $out;
    }
}
