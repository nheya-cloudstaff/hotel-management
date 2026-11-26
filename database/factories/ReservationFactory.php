<?php

namespace Database\Factories;

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'guest_id' => Guest::factory(),
            'room_id' => Room::factory(),
            'check_in' => '2026-11-27',
            'check_out' => '2026-11-29',
            'source' => BookingSource::Direct,
            'status' => ReservationStatus::Confirmed,
        ];
    }
}
