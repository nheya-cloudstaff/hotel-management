<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Sample accounts use the published password "password"; never create them on a live site.
        if (app()->isProduction()) {
            throw new RuntimeException('The sample data seeder must not run in production.');
        }

        Property::current();

        User::factory()->create([
            'name' => 'Hotel Manager',
            'email' => 'manager@harborlight.test',
            'role' => Role::Manager,
        ]);

        User::factory()->create([
            'name' => 'Mika Flores',
            'email' => 'reception@harborlight.test',
            'role' => Role::Receptionist,
        ]);

        User::factory()->create([
            'name' => 'Liza Reyes',
            'email' => 'housekeeping@harborlight.test',
            'role' => Role::Housekeeper,
        ]);

        // Rooms come after users so they can be assigned to the housekeeper.
        $this->call([RoomSeeder::class, WorkOrderSeeder::class, ReservationSeeder::class, ChannelSeeder::class]);
    }
}
