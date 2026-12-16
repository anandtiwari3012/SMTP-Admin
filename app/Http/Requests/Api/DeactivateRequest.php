<?php

namespace App\Http\Requests\Api;

class DeactivateRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'license_key' => ['required', 'string', 'min:12', 'max:128'],
            'product_id' => ['required', 'string', 'max:190'],
            'site_url' => ['required', 'url:http,https', 'max:2048'],
            'activation_token' => ['required', 'string', 'min:32', 'max:256'],
        ];
    }
}
