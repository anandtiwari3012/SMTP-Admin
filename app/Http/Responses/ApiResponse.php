<?php

namespace App\Http\Responses;

use App\Services\LicenseSigner;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ApiResponse
{
    public static function success(array $data = [], int $status = 200, ?string $message = null): Response
    {
        return self::make([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(string $code, string $message, int $status = 422, array $details = []): Response
    {
        return self::make([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => (object) $details,
            ],
            'data' => $details,
        ], $status);
    }

    private static function make(array $payload, int $status): Response
    {
        $payload['server_time'] = now()->toIso8601String();
        $payload['request_id'] = (string) Str::uuid();

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature = app(LicenseSigner::class)->sign($body);

        $headers = [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-License-Server-Time' => $payload['server_time'],
            'X-License-Request-Id' => $payload['request_id'],
        ];

        if ($signature !== null) {
            $headers['X-License-Signature'] = $signature;
            $headers['X-License-Signature-Alg'] = 'ed25519';
        }

        return response($body, $status, $headers);
    }
}
