<?php

namespace App\Console\Commands;

use App\Enums\SyncEventType;
use App\Models\ChannelSetting;
use App\Models\Property;
use App\Models\RoomType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Plays the part of Suitescape PH: signs a sample reservation event and posts it to this app's webhook.
 */
class SendSampleSuitescapeEvent extends Command
{
    protected $signature = 'suitescape:send-sample
        {type=created : created, modified or cancelled}
        {--listing= : Listing ID (defaults to the first mapped room type)}
        {--reference=SSP-SAMPLE-1 : Suitescape PH reservation reference}
        {--guest=Daniel Cruz : Guest name}
        {--nights=2 : Length of stay, starting tomorrow (business date + 1)}';

    protected $description = 'Send a signed sample Suitescape PH reservation event to the local webhook';

    public function handle(): int
    {
        $type = $this->argument('type');
        if (! in_array(SyncEventType::tryFrom("reservation.{$type}"), SyncEventType::inbound(), true)) {
            $this->error('Type must be created, modified or cancelled.');

            return self::INVALID;
        }

        $settings = ChannelSetting::current();
        $listing = $this->option('listing') ?: RoomType::whereNotNull('listing_id')->orderBy('name')->value('listing_id');

        if (! $settings->hasWebhookSecret() || $listing === null) {
            $this->error('Set a webhook secret and map a room type on the Channel manager page first.');

            return self::FAILURE;
        }

        $checkIn = Property::current()->business_date->toImmutable()->addDay();
        $body = json_encode([
            'event_id' => 'evt-'.Str::uuid(),
            'type' => "reservation.{$type}",
            'reservation' => [
                'external_reference' => $this->option('reference'),
                'listing_id' => $listing,
                'guest_name' => $this->option('guest'),
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkIn->addDays(max(1, (int) $this->option('nights')))->toDateString(),
            ],
        ], JSON_THROW_ON_ERROR);

        $response = Http::withBody($body, 'application/json')
            ->withHeaders(['X-Suitescape-Signature' => 'sha256='.hash_hmac('sha256', $body, $settings->webhook_secret)])
            ->acceptJson()
            ->post(url('/webhooks/suitescape'));

        $this->line("HTTP {$response->status()}: {$response->body()}");

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
