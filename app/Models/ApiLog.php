<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'activation_id', 'license_id', 'endpoint', 'request_status', 'response_status',
        'ip_address', 'identifier', 'message', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function activation()
    {
        return $this->belongsTo(Activation::class);
    }

    public function license()
    {
        return $this->belongsTo(License::class);
    }
}
