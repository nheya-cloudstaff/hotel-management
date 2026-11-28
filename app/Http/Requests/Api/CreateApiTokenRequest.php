<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Same credentials, throttling and deactivation rules as the web sign-in, plus a name for the token.
 */
class CreateApiTokenRequest extends LoginRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
