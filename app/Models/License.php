<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class License extends Model
{
    use HasFactory;

    public const STATUS_UNUSED = 'unused';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_REVOKED = 'revoked';

    public const STATUSES = [
        self::STATUS_UNUSED,
        self::STATUS_ACTIVE,
        self::STATUS_EXPIRED,
        self::STATUS_SUSPENDED,
        self::STATUS_REVOKED,
    ];

    protected $fillable = [
        'customer_id', 'product_id', 'plan_id', 'license_key_hash', 'license_key_prefix',
        'license_key_last4', 'status', 'source', 'activation_limit', 'starts_at', 'expires_at',
        'last_reminder_at', 'notes', 'created_by',
    ];

    protected $hidden = ['license_key_hash'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_reminder_at' => 'datetime',
            'activation_limit' => 'integer',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function activations()
    {
        return $this->hasMany(Activation::class);
    }

    public function activeActivations()
    {
        return $this->activations()->where('status', 'active');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function events()
    {
        return $this->hasMany(LicenseEvent::class)->latest('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function maskedKey(): string
    {
        $prefix = strtoupper(substr((string) $this->license_key_prefix, 0, 5));

        return ($prefix !== '' ? $prefix : 'SMTPX').'-••••-••••-••••-'.$this->license_key_last4;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isLifetime(): bool
    {
        return $this->expires_at === null;
    }

    public function hasStarted(): bool
    {
        return $this->starts_at === null || $this->starts_at->isPast();
    }

    public function activationLimit(): ?int
    {
        if ($this->activation_limit !== null) {
            return $this->activation_limit;
        }

        return $this->plan?->max_activations;
    }

    public function isUnlimited(): bool
    {
        return $this->activationLimit() === null;
    }

    public function remainingActivations(): ?int
    {
        $limit = $this->activationLimit();
        if ($limit === null) {
            return null;
        }

        return max(0, $limit - $this->activeActivations()->count());
    }

    public function isUsable(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && ! $this->isExpired()
            && $this->hasStarted();
    }

    /**
     * Synchronise persisted expiration state with the clock.
     */
    public function syncExpiration(): self
    {
        if ($this->status === self::STATUS_ACTIVE && $this->isExpired()) {
            $this->forceFill(['status' => self::STATUS_EXPIRED])->save();
        }

        return $this;
    }

    public function features(): array
    {
        $features = $this->plan?->features ?? [];

        return is_array($features) ? array_values($features) : [];
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'success',
            self::STATUS_UNUSED => 'secondary',
            self::STATUS_EXPIRED => 'warning',
            self::STATUS_SUSPENDED => 'info',
            self::STATUS_REVOKED => 'danger',
            default => 'secondary',
        };
    }
}
