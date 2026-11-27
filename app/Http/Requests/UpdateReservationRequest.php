<?php

namespace App\Http\Requests;

use App\Enums\ReservationAction;
use App\Http\Requests\Concerns\ValidatesRoomAvailability;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateReservationRequest extends FormRequest
{
    use ValidatesRoomAvailability;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', Rule::exists(Room::class, 'id')],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        /** @var Reservation $reservation */
        $reservation = $this->route('reservation');

        return [
            function (Validator $validator) use ($reservation) {
                if (! $reservation->allows(ReservationAction::Edit, Property::current()->business_date)) {
                    $validator->errors()->add('reservation', ReservationAction::Edit->rejection());
                }
            },
            fn (Validator $validator) => $this->ensureRoomIsAvailable($validator, $reservation),
        ];
    }
}
