<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'description' => fake()->sentence(3),
            'out_of_service_from' => null,
            'out_of_service_through' => null,
            'closed_at' => null,
        ];
    }
}
