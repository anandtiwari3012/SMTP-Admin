<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicenseEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'license_id', 'activation_id', 'type', 'description', 'ip_address', 'meta', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function license()
    {
        return $this->belongsTo(License::class);
    }

    public function activation()
    {
        return $this->belongsTo(Activation::class);
    }
}
