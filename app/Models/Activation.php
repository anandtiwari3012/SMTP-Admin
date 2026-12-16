<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Activation extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DEACTIVATED = 'deactivated';

    public const STATUS_REMOVED = 'removed';

    public const STATUS_BLOCKED = 'blocked';

    protected $fillable = [
        'license_id', 'site_url', 'site_url_hash', 'site_name', 'activation_token_hash',
        'status', 'environment', 'wordpress_version', 'plugin_version', 'php_version',
        'ip_address', 'user_agent', 'activated_at', 'last_verified_at', 'deactivated_at', 'notes',
    ];

    protected $hidden = ['activation_token_hash'];

    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
            'last_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function apiLogs()
    {
        return $this->hasMany(ApiLog::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'success',
            self::STATUS_DEACTIVATED => 'secondary',
            self::STATUS_REMOVED => 'warning',
            self::STATUS_BLOCKED => 'danger',
            default => 'secondary',
        };
    }
}
