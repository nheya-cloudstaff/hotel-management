<?php

namespace Database\Factories;

use App\Models\DailyReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyReport>
 */
class DailyReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_date' => '2026-11-25',
            'physical_rooms' => 6,
            'sellable_rooms' => 6,
            'rooms_occupied' => 0,
            'arrivals' => 0,
            'departures' => 0,
            'payments_taken' => 0,
            'closed_at' => now(),
        ];
    }
}
