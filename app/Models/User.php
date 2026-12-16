<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_LICENSE_MANAGER = 'license_manager';

    public const ROLE_SUPPORT_MANAGER = 'support_manager';

    public const ROLE_READ_ONLY = 'read_only';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_LICENSE_MANAGER,
        self::ROLE_SUPPORT_MANAGER,
        self::ROLE_READ_ONLY,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function hasAnyRole(array $roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function canWrite(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPER_ADMIN,
            self::ROLE_LICENSE_MANAGER,
            self::ROLE_SUPPORT_MANAGER,
        ]);
    }

    public function canManageLicenses(): bool
    {
        return $this->hasAnyRole([self::ROLE_SUPER_ADMIN, self::ROLE_LICENSE_MANAGER]);
    }

    public function canManageBilling(): bool
    {
        return $this->hasAnyRole([self::ROLE_SUPER_ADMIN, self::ROLE_LICENSE_MANAGER]);
    }

    public function canManageSettings(): bool
    {
        return $this->isSuperAdmin();
    }

    public function roleLabel(): string
    {
        return ucwords(str_replace('_', ' ', $this->role));
    }
}
