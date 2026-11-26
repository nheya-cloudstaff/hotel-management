<?php

namespace Database\Seeders;

use App\Enums\InventoryStatus;
use App\Enums\RoomReadiness;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

class RoomSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'Deluxe Queen' => [320000, [
                ['101', RoomReadiness::Clean, InventoryStatus::Sellable],
                ['102', RoomReadiness::Clean, InventoryStatus::Sellable],
                ['103', RoomReadiness::Dirty, InventoryStatus::OutOfService],
            ]],
            'Premier Twin' => [410000, [
                ['201', RoomReadiness::Clean, InventoryStatus::Sellable],
                ['202', RoomReadiness::Inspected, InventoryStatus::Sellable],
            ]],
            'Family Suite' => [560000, [
                ['301', RoomReadiness::Cleaning, InventoryStatus::Sellable],
            ]],
        ];

        foreach ($types as $name => [$rate, $rooms]) {
            $type = RoomType::create(['name' => $name, 'base_rate' => $rate]);

            foreach ($rooms as [$number, $readiness, $inventory]) {
                $type->rooms()->create([
                    'number' => $number,
                    'readiness' => $readiness,
                    'inventory_status' => $inventory,
                ]);
            }
        }
    }
}
