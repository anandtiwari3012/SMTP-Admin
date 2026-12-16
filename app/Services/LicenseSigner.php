<?php

namespace App\Services;

class LicenseSigner
{
    public function sign(string $body): ?string
    {
        $secret = base64_decode((string) config('licensing.signing.private_key'), true);

        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            return null;
        }

        return base64_encode(sodium_crypto_sign_detached($body, $secret));
    }

    public function publicKey(): ?string
    {
        $key = (string) config('licensing.signing.public_key');

        return $key !== '' ? $key : null;
    }
}
