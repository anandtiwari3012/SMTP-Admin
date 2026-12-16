<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'name', 'slug', 'price', 'currency', 'billing_interval',
        'duration_days', 'max_activations', 'trial_days', 'features', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'features' => 'array',
            'max_activations' => 'integer',
            'duration_days' => 'integer',
            'trial_days' => 'integer',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function licenses()
    {
        return $this->hasMany(License::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isUnlimited(): bool
    {
        return $this->max_activations === null;
    }

    public function billingLabel(): string
    {
        return match ($this->billing_interval) {
            'monthly' => 'Monthly',
            'yearly' => 'Yearly',
            'lifetime' => 'Lifetime',
            default => $this->duration_days ? 'Every '.$this->duration_days.' days' : 'Custom',
        };
    }

    public function durationLabel(): string
    {
        if ($this->billing_interval === 'lifetime' || $this->duration_days === null) {
            return 'Lifetime';
        }

        return $this->duration_days.' days';
    }
}
