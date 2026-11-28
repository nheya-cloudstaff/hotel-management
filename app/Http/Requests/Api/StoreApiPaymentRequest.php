<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\StorePaymentRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The web payment rules, except the amount is a whole number of centavos rather than pesos.
 */
class StoreApiPaymentRequest extends StorePaymentRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'amount' => ['required', 'integer', 'gt:0', 'max:1000000000'],
        ];
    }

    public function centavos(): int
    {
        return (int) $this->validated('amount');
    }
}
