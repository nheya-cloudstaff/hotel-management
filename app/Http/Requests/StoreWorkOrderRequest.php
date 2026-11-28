<?php

namespace App\Http\Requests;

use App\Models\Property;
use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkOrderRequest extends FormRequest
{
    public const BEFORE_BUSINESS_DATE = 'The out-of-service date cannot be before the business date.';

    /**
     * Conflicts with existing reservations are checked under the room lock in the controller.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', Rule::exists(Room::class, 'id')],
            'description' => ['required', 'string', 'max:500'],
            'out_of_service_through' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Property::current()->business_date->toDateString()],
        ];
    }

    public function messages(): array
    {
        return ['out_of_service_through.after_or_equal' => self::BEFORE_BUSINESS_DATE];
    }
}
