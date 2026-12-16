<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'email', 'company', 'phone', 'country', 'status', 'notes',
    ];

    public function licenses()
    {
        return $this->hasMany(License::class);
    }

    public function activations()
    {
        return $this->hasManyThrough(Activation::class, License::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function activeLicensesCount(): int
    {
        return $this->licenses()->where('status', 'active')->count();
    }
}
