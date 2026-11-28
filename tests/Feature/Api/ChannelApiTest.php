<?php

use App\Enums\Role;
use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Jobs\PushSyncEvent;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\Property;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $this->suite = RoomType::factory()->create(['name' => 'Family Suite', 'base_rate' => 560000]);
    Sanctum::actingAs($this->manager);
    Queue::fake();
});

function apiConnectChannel(): void
{
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'secret-key-123', 'webhook_secret' => 'hook-secret-456', 'enabled' => true]);
}

test('the channel shows its status, mappings and sync activity without secrets', function () {
    apiConnectChannel();
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);
    $failed = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired, 'attempts' => 4, 'last_error' => 'Suitescape PH responded 503.']);
    $newer = SyncEvent::create(['event' => SyncEventType::Availability, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Synced, 'attempts' => 1]);

    $response = $this->getJson('/api/v1/channel')
        ->assertOk()
        ->assertJsonPath('data.settings', ['base_url' => 'https://suitescape.test', 'enabled' => true, 'api_key_set' => true, 'webhook_secret_set' => true])
        ->assertJsonPath('data.room_types', [
            ['id' => $this->queen->id, 'name' => 'Deluxe Queen', 'listing_id' => 'SSP-DQ', 'mapped' => true],
            ['id' => $this->suite->id, 'name' => 'Family Suite', 'listing_id' => null, 'mapped' => false],
        ])
        ->assertJsonPath('data.sync_events.data.0.id', $failed->id)
        ->assertJsonPath('data.sync_events.data.0.status', 'retry_required')
        ->assertJsonPath('data.sync_events.data.0.retryable', true)
        ->assertJsonPath('data.sync_events.data.0.last_error', 'Suitescape PH responded 503.')
        ->assertJsonPath('data.sync_events.data.1.id', $newer->id)
        ->assertJsonPath('data.sync_events.meta.total', 2);

    expect($response->getContent())->not->toContain('secret-key-123')->not->toContain('hook-secret-456');
});

test('settings are saved with write-only secrets and logged', function () {
    $response = $this->putJson('/api/v1/channel/settings', ['base_url' => 'https://suitescape.test', 'api_key' => 'secret-key-123', 'webhook_secret' => 'hook-secret-456', 'enabled' => true])
        ->assertOk()
        ->assertJsonPath('data.settings', ['base_url' => 'https://suitescape.test', 'enabled' => true, 'api_key_set' => true, 'webhook_secret_set' => true]);

    $this->putJson('/api/v1/channel/settings', ['base_url' => 'https://suitescape.test/v2', 'api_key' => '', 'webhook_secret' => '', 'enabled' => true])->assertOk();

    $settings = ChannelSetting::current();
    expect($settings->api_key)->toBe('secret-key-123')
        ->and($settings->webhook_secret)->toBe('hook-secret-456')
        ->and($settings->base_url)->toBe('https://suitescape.test/v2')
        ->and(DB::table('channel_settings')->value('api_key'))->not->toBe('secret-key-123')
        ->and($response->getContent())->not->toContain('secret-key-123')
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager updated the Suitescape PH channel settings.');
});

test('enabling requires a base url and an api key', function () {
    $this->putJson('/api/v1/channel/settings', ['base_url' => '', 'api_key' => '', 'webhook_secret' => '', 'enabled' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'base_url' => 'A base URL is required to enable the channel.',
            'api_key' => 'An API key is required to enable the channel.',
        ]);

    expect(ChannelSetting::current()->enabled)->toBeFalse()->and(ActivityLog::count())->toBe(0);
});

test('a room type can be mapped and unmapped', function () {
    apiConnectChannel();

    $this->putJson("/api/v1/room-types/{$this->queen->id}/listing", ['listing_id' => 'SSP-DQ'])
        ->assertOk()
        ->assertJsonPath('data', ['id' => $this->queen->id, 'name' => 'Deluxe Queen', 'listing_id' => 'SSP-DQ', 'mapped' => true]);

    expect(SyncEvent::where('room_type_id', $this->queen->id)->count())->toBeGreaterThan(0);
    Queue::assertPushed(PushSyncEvent::class);

    $this->putJson("/api/v1/room-types/{$this->queen->id}/listing", ['listing_id' => null])
        ->assertOk()
        ->assertJsonPath('data.mapped', false);

    expect(ActivityLog::pluck('description')->all())->toBe([
        'Hotel Manager mapped Deluxe Queen to Suitescape PH listing SSP-DQ.',
        'Hotel Manager unmapped Deluxe Queen from Suitescape PH.',
    ]);
});

test('a listing can only be mapped to one room type', function () {
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);

    $this->putJson("/api/v1/room-types/{$this->suite->id}/listing", ['listing_id' => 'SSP-DQ'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['listing_id' => 'Another room type is already mapped to this listing.']);

    expect($this->suite->fresh()->listing_id)->toBeNull()->and(ActivityLog::count())->toBe(0);
});

test('a failed sync can be retried', function () {
    apiConnectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired]);

    $this->postJson("/api/v1/sync-events/{$event->id}/retry")
        ->assertOk()
        ->assertJsonPath('data.id', $event->id)
        ->assertJsonPath('data.status', 'pending');

    expect($event->fresh()->status)->toBe(SyncStatus::Pending)
        ->and(ActivityLog::pluck('description')->last())->toBe("Hotel Manager retried Suitescape PH sync {$event->reference}.");
    Queue::assertPushed(PushSyncEvent::class);
});

test('retries need an enabled channel and a failed sync', function () {
    apiConnectChannel();
    $synced = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Synced]);
    $failed = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired]);

    $this->postJson("/api/v1/sync-events/{$synced->id}/retry")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sync_event' => 'Only failed or stuck syncs can be retried.']);

    ChannelSetting::current()->update(['enabled' => false]);
    $this->postJson("/api/v1/sync-events/{$failed->id}/retry")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sync_event' => 'Enable the Suitescape PH channel before retrying.']);

    expect($failed->fresh()->status)->toBe(SyncStatus::RetryRequired)->and(ActivityLog::count())->toBe(0);
});

test('the channel api is manager only', function (Role $role, string $method, string $path) {
    Sanctum::actingAs(User::factory()->create(['role' => $role]));
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired]);
    $path = str_replace(['{type}', '{event}'], [(string) $this->queen->id, (string) $event->id], $path);

    $this->json($method, $path, ['listing_id' => 'SSP-DQ', 'base_url' => 'https://x.test', 'enabled' => false])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($this->queen->fresh()->listing_id)->toBeNull()->and($event->fresh()->status)->toBe(SyncStatus::RetryRequired);
})->with(function () {
    $cases = [];
    foreach ([Role::Receptionist, Role::Housekeeper] as $role) {
        foreach ([['GET', '/api/v1/channel'], ['PUT', '/api/v1/channel/settings'], ['PUT', '/api/v1/room-types/{type}/listing'], ['POST', '/api/v1/sync-events/{event}/retry']] as [$method, $path]) {
            $cases["{$role->value} {$method} {$path}"] = [$role, $method, $path];
        }
    }

    return $cases;
});
