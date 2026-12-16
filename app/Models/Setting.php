<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['key', 'value', 'encrypted', 'updated_at'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::find($key);
        if (! $setting) {
            return $default;
        }

        if ($setting->encrypted && $setting->value) {
            try {
                return Crypt::decryptString($setting->value);
            } catch (\Throwable) {
                return $default;
            }
        }

        return $setting->value;
    }

    public static function put(string $key, mixed $value, bool $encrypted = false): void
    {
        static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $encrypted && $value !== null ? Crypt::encryptString((string) $value) : $value,
                'encrypted' => $encrypted,
                'updated_at' => now(),
            ]
        );
    }

    public static function forget(string $key): void
    {
        static::whereKey($key)->delete();
    }
}
