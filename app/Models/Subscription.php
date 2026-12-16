<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id', 'license_id', 'plan_id', 'status', 'billing_interval', 'amount',
        'currency', 'gateway', 'gateway_subscription_id', 'starts_at', 'ends_at',
        'cancelled_at', 'next_billing_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'next_billing_at' => 'datetime',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'active' => 'success',
            'pending' => 'warning',
            'past_due' => 'warning',
            'cancelled' => 'secondary',
            'suspended' => 'info',
            'expired' => 'danger',
            default => 'secondary',
        };
    }
}
