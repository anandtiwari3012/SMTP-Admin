<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'product_identifier', 'description', 'status',
    ];

    public function plans()
    {
        return $this->hasMany(Plan::class);
    }

    public function licenses()
    {
        return $this->hasMany(License::class);
    }
}
