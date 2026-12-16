<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateLicenseKeys extends Command
{
    protected $signature = 'license:keys {--write : Write the generated keys into .env}';

    protected $description = 'Generate an Ed25519 key pair for signing API responses';

    public function handle(): int
    {
        $keypair = sodium_crypto_sign_keypair();
        $public = base64_encode(sodium_crypto_sign_publickey($keypair));
        $private = base64_encode(sodium_crypto_sign_secretkey($keypair));
        $pepper = base64_encode(random_bytes(32));

        $this->line('LICENSE_SIGNING_PUBLIC_KEY='.$public);
        $this->line('LICENSE_SIGNING_PRIVATE_KEY='.$private);
        $this->line('LICENSE_KEY_PEPPER='.$pepper);

        if ($this->option('write')) {
            $path = base_path('.env');
            if (! is_file($path) || ! is_writable($path)) {
                $this->error('.env is not writable.');

                return self::FAILURE;
            }

            $contents = file_get_contents($path);
            $values = [
                'LICENSE_SIGNING_PUBLIC_KEY' => $public,
                'LICENSE_SIGNING_PRIVATE_KEY' => $private,
                'LICENSE_KEY_PEPPER' => $pepper,
            ];

            foreach ($values as $key => $value) {
                if (preg_match('/^'.$key.'=.*$/m', $contents)) {
                    $contents = preg_replace('/^'.$key.'=.*$/m', $key.'='.$value, $contents);
                } else {
                    $contents .= PHP_EOL.$key.'='.$value;
                }
            }

            file_put_contents($path, $contents);
            $this->warn('Written to .env. Existing license key hashes will stop matching if the pepper changed.');
        }

        return self::SUCCESS;
    }
}
