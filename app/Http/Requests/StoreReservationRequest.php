<?php

namespace App\Http\Requests;

use App\Enums\BookingSource;
use App\Enums\InventoryStatus;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReservationRequest extends FormRequest
{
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
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $room = Room::findOrFail($this->integer('room_id'));

                if ($room->inventory_status === InventoryStatus::OutOfService) {
                    $validator->errors()->add('room_id', "Room {$room->number} is out of service.");

                    return;
                }

                if (Reservation::overlapping($room->id, $this->input('check_in'), $this->input('check_out'))->exists()) {
                    $validator->errors()->add('room_id', "Room {$room->number} is already booked for some of those nights.");
                }
            },
        ];
    }
}
