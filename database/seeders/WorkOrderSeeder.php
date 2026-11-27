<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Seeder;

class WorkOrderSeeder extends Seeder
{
    /**
     * Room 103 is out of service for an aircon repair through two days after the business date.
     */
    public function run(): void
    {
        $today = Property::current()->business_date;
        $room = Room::where('number', '103')->firstOrFail();

        $room->workOrders()->create([
            'description' => 'Aircon unit leaking',
            'out_of_service_from' => $today,
            'out_of_service_through' => $today->copy()->addDays(2),
            'opened_by' => User::where('role', Role::Manager)->value('id'),
        ]);
        $room->syncInventoryStatus($today);
    }
}
