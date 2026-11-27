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
use Illuminate\Support\Str;

class ReservationSeeder extends Seeder
{
    public function run(): void
    {
        $today = Property::current()->business_date;

        $samples = [
            ['guest' => 'Maria Santos', 'phone' => '+63 917 555 0101', 'room' => '101', 'from' => -1, 'to' => 2, 'source' => BookingSource::Suitescape, 'status' => ReservationStatus::CheckedIn],
            ['guest' => 'Paolo Reyes', 'phone' => '+63 918 555 0102', 'room' => '102', 'from' => 0, 'to' => 3, 'source' => BookingSource::WalkIn, 'status' => ReservationStatus::Confirmed],
            ['guest' => 'Andrea Lim', 'phone' => '+63 919 555 0103', 'room' => '201', 'from' => -2, 'to' => 0, 'source' => BookingSource::Direct, 'status' => ReservationStatus::CheckedIn, 'paid' => true],
            ['guest' => 'Daniel Cruz', 'phone' => '+63 920 555 0104', 'room' => '201', 'from' => 1, 'to' => 4, 'source' => BookingSource::Suitescape, 'status' => ReservationStatus::Confirmed],
            ['guest' => 'Camille Tan', 'phone' => '+63 921 555 0105', 'room' => '301', 'from' => 0, 'to' => 4, 'source' => BookingSource::Direct, 'status' => ReservationStatus::Confirmed],
        ];

        foreach ($samples as $sample) {
            $guest = Guest::firstOrCreate(['name' => $sample['guest']], [
                'email' => Str::slug($sample['guest'], '.').'@example.test',
                'phone' => $sample['phone'],
            ]);
            $reservation = $guest->reservations()->create([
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
