<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CloseBusinessDateRequest extends FormRequest
{
    /**
     * The business date the manager reviewed; the close is rejected if it has moved on since.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'business_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
