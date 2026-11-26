<?php

namespace Database\Factories;

use App\Enums\InventoryStatus;
use App\Enums\RoomReadiness;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        return [
            'number' => (string) fake()->unique()->numberBetween(100, 999),
            'room_type_id' => RoomType::factory(),
            'readiness' => RoomReadiness::Clean,
            'inventory_status' => InventoryStatus::Sellable,
        ];
    }
}
