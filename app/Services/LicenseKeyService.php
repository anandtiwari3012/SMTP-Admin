<?php

namespace App\Services;

use App\Models\License;
use Illuminate\Support\Str;

class LicenseKeyService
{
    /**
     * Unambiguous alphabet (no 0/O/1/I) for keys that humans may type.
     */
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function generateKey(?string $prefix = null, ?int $groups = null, ?int $groupLength = null): string
    {
        $prefix ??= (string) config('licensing.key.prefix', 'SMTPX');
        $groups ??= (int) config('licensing.key.groups', 4);
        $groupLength ??= (int) config('licensing.key.group_length', 4);

        $groups = max(1, min(8, $groups));
        $groupLength = max(2, min(8, $groupLength));

        $parts = [$this->normalizePrefix($prefix)];
        for ($g = 0; $g < $groups; $g++) {
            $part = '';
            for ($i = 0; $i < $groupLength; $i++) {
                $part .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $parts[] = $part;
        }

        return implode('-', $parts);
    }

    /**
     * Normalise user supplied keys so spaces, dashes and lower case do not
     * prevent a valid key from being recognised.
     */
    public function normalize(string $key): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($key)) ?? '');
    }

    public function hash(string $key): string
    {
        $pepper = (string) config('licensing.key.pepper');

        if ($pepper === '') {
            $pepper = (string) config('app.key');
        }

        return hash_hmac('sha256', $this->normalize($key), $pepper);
    }

    public function last4(string $key): string
    {
        return substr($this->normalize($key), -4);
    }

    public function prefix(string $key): string
    {
        $normalized = $this->normalize($key);

        return substr($normalized, 0, 8);
    }

    /**
     * Find a license by the presented plaintext key without ever storing it.
     */
    public function findLicense(string $presentedKey): ?License
    {
        $normalized = $this->normalize($presentedKey);

        if (strlen($normalized) < 12 || strlen($normalized) > 128) {
            return null;
        }

        return License::with(['customer', 'product', 'plan'])
            ->where('license_key_hash', $this->hash($presentedKey))
            ->first();
    }

    public function generateUniqueKey(?string $prefix = null): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $key = $this->generateKey($prefix);
            if (! License::where('license_key_hash', $this->hash($key))->exists()) {
                return $key;
            }
        }

        throw new \RuntimeException('Unable to generate a unique license key.');
    }

    private function normalizePrefix(string $prefix): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix) ?? 'SMTPX');

        return $prefix !== '' ? substr($prefix, 0, 12) : 'SMTPX';
    }

    /**
     * Token handed to a single site after activation. Only its hash is stored.
     */
    public function generateActivationToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hashActivationToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function newReference(string $prefix = 'INV'): string
    {
        return strtoupper($prefix).'-'.now()->format('Ymd').'-'.strtoupper(Str::random(10));
    }
}
