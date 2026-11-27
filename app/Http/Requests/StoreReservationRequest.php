<?php

namespace App\Http\Requests;

use App\Enums\BookingSource;
use App\Http\Requests\Concerns\ValidatesRoomAvailability;
use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReservationRequest extends FormRequest
{
    use ValidatesRoomAvailability;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'guest_name' => ['required', 'string', 'max:255'],
            'room_id' => ['required', 'integer', Rule::exists(Room::class, 'id')],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'source' => ['required', Rule::enum(BookingSource::class)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->ensureRoomIsAvailable($validator)];
    }
}
