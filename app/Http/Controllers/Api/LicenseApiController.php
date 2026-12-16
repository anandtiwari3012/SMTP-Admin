<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ActivateRequest;
use App\Http\Requests\Api\DeactivateRequest;
use App\Http\Requests\Api\VerifyRequest;
use App\Http\Responses\ApiResponse;
use App\Services\LicenseService;
use App\Services\LicenseSigner;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LicenseApiController extends Controller
{
    public function __construct(private readonly LicenseService $licenses) {}

    public function activate(ActivateRequest $request): Response
    {
        $result = $this->licenses->activate($request->validated(), $request->ip(), $request->userAgent());

        return $this->respond($request, $result);
    }

    public function verify(VerifyRequest $request): Response
    {
        $result = $this->licenses->verify($request->validated(), $request->ip(), $request->userAgent());

        return $this->respond($request, $result);
    }

    public function deactivate(DeactivateRequest $request): Response
    {
        $result = $this->licenses->deactivate($request->validated(), $request->ip());

        return $this->respond($request, $result);
    }

    public function licenseInfo(VerifyRequest $request): Response
    {
        $result = $this->licenses->licenseInfo($request->validated(), $request->ip());

        return $this->respond($request, $result);
    }

    public function publicKey(LicenseSigner $signer): Response
    {
        return ApiResponse::success([
            'algorithm' => 'ed25519',
            'public_key' => $signer->publicKey(),
        ]);
    }

    private function respond(Request $request, array $result): Response
    {
        $license = $result['license'] ?? null;
        $activation = $result['activation'] ?? null;

        $request->attributes->set('api_license_id', $license?->id);
        $request->attributes->set('api_activation_id', $activation?->id);
        $request->attributes->set('api_status', $result['code']);
        $request->attributes->set('api_identifier', $license?->maskedKey() ?? 'unknown-key');
        $request->attributes->set('api_message', mb_substr((string) $result['message'], 0, 500));

        if ($result['ok']) {
            return ApiResponse::success($result['data'] ?? [], $result['status'], $result['message']);
        }

        return ApiResponse::error(
            $result['code'],
            $result['message'],
            $result['status'],
            [
                'license_status' => $license?->status,
                'activation_status' => $activation?->status,
            ]
        );
    }
}
