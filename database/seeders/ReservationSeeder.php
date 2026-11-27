<?php

namespace Database\Seeders;

use App\Enums\BookingSource;
use App\Enums\FolioEntryType;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Room;
use Illuminate\Database\Seeder;

class ReservationSeeder extends Seeder
{
    public function run(): void
    {
        $today = Property::current()->business_date;

        $samples = [
            ['guest' => 'Maria Santos', 'room' => '101', 'from' => -1, 'to' => 2, 'source' => BookingSource::Suitescape, 'status' => ReservationStatus::CheckedIn],
            ['guest' => 'Paolo Reyes', 'room' => '102', 'from' => 0, 'to' => 3, 'source' => BookingSource::WalkIn, 'status' => ReservationStatus::Confirmed],
            ['guest' => 'Andrea Lim', 'room' => '201', 'from' => -2, 'to' => 0, 'source' => BookingSource::Direct, 'status' => ReservationStatus::CheckedIn, 'paid' => true],
            ['guest' => 'Daniel Cruz', 'room' => '201', 'from' => 1, 'to' => 4, 'source' => BookingSource::Suitescape, 'status' => ReservationStatus::Confirmed],
            ['guest' => 'Camille Tan', 'room' => '301', 'from' => 0, 'to' => 4, 'source' => BookingSource::Direct, 'status' => ReservationStatus::Confirmed],
        ];

        foreach ($samples as $sample) {
            $reservation = Guest::firstOrCreate(['name' => $sample['guest']])->reservations()->create([
                'room_id' => Room::where('number', $sample['room'])->value('id'),
                'check_in' => $today->copy()->addDays($sample['from']),
                'check_out' => $today->copy()->addDays($sample['to']),
                'source' => $sample['source'],
                'status' => $sample['status'],
            ]);
            $reservation->postRoomCharge();

            if ($sample['paid'] ?? false) {
                $reservation->folioEntries()->create([
                    'type' => FolioEntryType::Payment,
                    'description' => 'Cash payment',
                    'amount' => $reservation->balance(),
                    'method' => PaymentMethod::Cash,
                ]);
            }
        }
    }
}
