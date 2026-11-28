<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\UpdateRoomTypeRateRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The web rate rules, except the rate is a whole number of centavos rather than pesos.
 */
class UpdateApiRoomTypeRateRequest extends UpdateRoomTypeRateRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'base_rate' => ['required', 'integer', 'gt:0', 'max:100000000'],
        ];
    }

    public function centavos(): int
    {
        return (int) $this->validated('base_rate');
    }
}
