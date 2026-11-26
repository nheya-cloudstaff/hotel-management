<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomTypeRateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'base_rate' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
        ];
    }

    public function centavos(): int
    {
        return (int) round((float) $this->validated('base_rate') * 100);
    }
}
