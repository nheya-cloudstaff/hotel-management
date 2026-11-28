<?php

namespace App\Http\Resources;

use App\Models\Guest;
use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A guest's contact details and every stay, newest first. Needs `reservations.room` loaded in that order.
 *
 * @mixin Guest
 */
class GuestDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'reservations' => $this->reservations->map(fn (Reservation $reservation) => [
                'id' => $reservation->id,
                'room' => $reservation->room->number,
                'check_in' => $reservation->check_in->toDateString(),
                'check_out' => $reservation->check_out->toDateString(),
                'source' => $reservation->source->value,
                'status' => $reservation->status->value,
            ])->all(),
        ];
    }
}
