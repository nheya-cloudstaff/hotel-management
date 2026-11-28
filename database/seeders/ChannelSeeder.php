<?php

namespace Database\Seeders;

use App\Models\ChannelSetting;
use App\Models\RoomType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ChannelSeeder extends Seeder
{
    /**
     * Connect to the local fake Suitescape PH server. Runs last so seeding other data queues no pushes.
     */
    public function run(): void
    {
        ChannelSetting::current()->update([
            'base_url' => rtrim(config('app.url'), '/').'/fake-suitescape',
            'api_key' => 'local-dev-key',
            // Random per install, so no published secret can sign webhooks. suitescape:send-sample reads it back.
            'webhook_secret' => Str::random(40),
            'enabled' => true,
        ]);

        // Mapping quietly: a seeded mapping shouldn't fire a push before anyone starts the queue worker.
        RoomType::where('name', 'Deluxe Queen')->first()?->updateQuietly(['listing_id' => 'SSP-HARBOR-DQ']);
        RoomType::where('name', 'Premier Twin')->first()?->updateQuietly(['listing_id' => 'SSP-HARBOR-PT']);
    }
}
