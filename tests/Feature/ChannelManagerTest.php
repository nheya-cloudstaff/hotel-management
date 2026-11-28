<?php

use App\Enums\Role;
use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Jobs\PushSyncEvent;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->actingAs($this->manager);

    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $this->suite = RoomType::factory()->create(['name' => 'Family Suite', 'base_rate' => 560000]);
    $this->room101 = Room::factory()->for($this->queen)->create(['number' => '101']);
    $this->room102 = Room::factory()->for($this->queen)->create(['number' => '102']);
    $this->room301 = Room::factory()->for($this->suite)->create(['number' => '301']);

    // One fake for the whole test; tests switch the simulated status code (later Http::fake calls would not override it).
    $this->suitescapeStatus = 200;
    Http::fake(['suitescape.test/*' => fn () => Http::response(['status' => test()->suitescapeStatus === 200 ? 'ok' : 'down'], test()->suitescapeStatus)]);
});

function connectChannel(): void
{
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'secret-key', 'webhook_secret' => 'hook', 'enabled' => true]);
    test()->queen->updateQuietly(['listing_id' => 'SSP-DQ']);
}

function sentTo(string $path): array
{
    return Http::recorded(fn (Request $request) => $request->url() === "https://suitescape.test/v1/listings/{$path}")
        ->map(fn ($pair) => $pair[0])->all();
}

test('settings are saved with the key and secret encrypted and write-only', function () {
    $this->put('/channel-manager/settings', [
        'base_url' => 'https://suitescape.test', 'api_key' => 'secret-key', 'webhook_secret' => 'hook-secret', 'enabled' => true,
    ])->assertSessionHasNoErrors();

    $settings = ChannelSetting::current();
    $raw = DB::table('channel_settings')->first();
    expect($settings->api_key)->toBe('secret-key')
        ->and($settings->webhook_secret)->toBe('hook-secret')
        ->and($raw->api_key)->not->toContain('secret-key')
        ->and($raw->webhook_secret)->not->toContain('hook-secret')
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager updated the Suitescape PH channel settings.');

    $this->put('/channel-manager/settings', ['base_url' => 'https://suitescape.test/v2', 'api_key' => '', 'webhook_secret' => '', 'enabled' => true])
        ->assertSessionHasNoErrors();

    expect(ChannelSetting::current()->api_key)->toBe('secret-key')
        ->and(ChannelSetting::current()->base_url)->toBe('https://suitescape.test/v2');

    $this->get('/channel-manager')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('channel-manager')
            ->where('settings', ['base_url' => 'https://suitescape.test/v2', 'enabled' => true, 'api_key_set' => true, 'webhook_secret_set' => true]));
});

test('enabling requires a base URL and an API key', function () {
    $this->put('/channel-manager/settings', ['base_url' => '', 'api_key' => '', 'webhook_secret' => '', 'enabled' => true])
        ->assertSessionHasErrors(['base_url', 'api_key']);

    $this->put('/channel-manager/settings', ['base_url' => 'not a url', 'api_key' => 'k', 'webhook_secret' => '', 'enabled' => false])
        ->assertSessionHasErrors('base_url');

    expect(ChannelSetting::current()->enabled)->toBeFalse();
});

test('mapping a room type shows its status and pushes availability and rate', function () {
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'secret-key', 'enabled' => true]);

    $this->put("/room-types/{$this->queen->id}/listing", ['listing_id' => 'SSP-DQ'])->assertSessionHasNoErrors();

    expect(sentTo('SSP-DQ/availability'))->toHaveCount(1)
        ->and(sentTo('SSP-DQ/rate'))->toHaveCount(1)
        ->and(SyncEvent::pluck('status')->unique()->all())->toBe([SyncStatus::Synced])
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager mapped Deluxe Queen to Suitescape PH listing SSP-DQ.');

    $this->get('/channel-manager')
        ->assertInertia(fn (Assert $page) => $page->where('room_types', [
            ['id' => $this->queen->id, 'name' => 'Deluxe Queen', 'listing_id' => 'SSP-DQ', 'mapped' => true],
            ['id' => $this->suite->id, 'name' => 'Family Suite', 'listing_id' => null, 'mapped' => false],
        ]));
});

test('availability pushes follow the documented contract', function () {
    connectChannel();
    Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-27']);
    WorkOrder::factory()->for($this->room102)->create(['out_of_service_from' => '2026-11-27', 'out_of_service_through' => '2026-11-27']);
    SyncEvent::query()->delete();

    $this->post('/reservations', ['guest_name' => 'Juan Cruz', 'room_id' => $this->room102->id, 'check_in' => '2026-11-28', 'check_out' => '2026-11-29', 'source' => 'direct'])
        ->assertSessionHasNoErrors();

    $event = SyncEvent::sole();
    $request = collect(sentTo('SSP-DQ/availability'))->last();
    expect($request->method())->toBe('PUT')
        ->and($request->header('Authorization'))->toBe(['Bearer secret-key'])
        ->and($request->header('Idempotency-Key'))->toBe(["{$event->reference}-1"])
        ->and($request['reference'])->toBe($event->reference)
        ->and($request['start_date'])->toBe('2026-11-26')
        ->and($request['end_date'])->toBe('2026-12-26')
        ->and(count($request['nights']))->toBe(30)
        ->and(array_slice($request['nights'], 0, 4))->toBe([
            ['date' => '2026-11-26', 'available' => 1],
            ['date' => '2026-11-27', 'available' => 1],
            ['date' => '2026-11-28', 'available' => 1],
            ['date' => '2026-11-29', 'available' => 2],
        ])
        ->and($event->event->value)->toBe('availability.updated')
        ->and($event->room_type_id)->toBe($this->queen->id)
        ->and($event->status)->toBe(SyncStatus::Synced);
});

test('rate changes push the base rate', function () {
    connectChannel();

    $this->put("/room-types/{$this->queen->id}/rate", ['base_rate' => '3500'])->assertSessionHasNoErrors();

    $request = sentTo('SSP-DQ/rate')[0];
    expect($request['currency'])->toBe('PHP')
        ->and($request['base_rate'])->toBe('3500.00')
        ->and(SyncEvent::sole()->event->value)->toBe('rate.updated');
});

test('availability changes queue a sync for the affected mapped room types', function (Closure $change, int $expected) {
    connectChannel();
    $this->suite->updateQuietly(['listing_id' => 'SSP-FS']);
    $stay = Reservation::factory()->for($this->room101)->for(Guest::factory()->create())->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-28']);
    SyncEvent::query()->delete();

    $change($this, $stay);

    expect(SyncEvent::count())->toBe($expected);
})->with([
    'edit into another room type' => [fn ($t, $stay) => $t->put("/reservations/{$stay->id}", ['room_id' => $t->room301->id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-28']), 2],
    'cancel' => [fn ($t, $stay) => $t->post("/reservations/{$stay->id}/cancel"), 1],
    'no-show' => [fn ($t, $stay) => $t->post("/night-audit/arrivals/{$stay->id}/no-show"), 1],
    'check-in does not change availability' => [fn ($t, $stay) => $t->post("/reservations/{$stay->id}/check-in"), 0],
    'open a work order' => [fn ($t) => $t->post('/work-orders', ['room_id' => $t->room301->id, 'description' => 'Leak', 'out_of_service_through' => '2026-11-30']), 1],
    'work order without dates' => [fn ($t) => $t->post('/work-orders', ['room_id' => $t->room301->id, 'description' => 'Squeaky door']), 0],
]);

test('clearing an out-of-service work order queues a sync', function () {
    connectChannel();
    $order = WorkOrder::factory()->for($this->room101)->create(['out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-28']);
    SyncEvent::query()->delete();

    $this->post("/work-orders/{$order->id}/clear")->assertSessionHasNoErrors();

    expect(SyncEvent::sole()->event->value)->toBe('availability.updated');
});

test('nothing is queued when the channel is disabled or the type is unmapped', function () {
    connectChannel();
    ChannelSetting::current()->update(['enabled' => false]);

    $this->post('/reservations', ['guest_name' => 'A', 'room_id' => $this->room101->id, 'check_in' => '2026-11-28', 'check_out' => '2026-11-29', 'source' => 'direct']);
    ChannelSetting::current()->update(['enabled' => true]);
    $this->post('/reservations', ['guest_name' => 'B', 'room_id' => $this->room301->id, 'check_in' => '2026-11-28', 'check_out' => '2026-11-29', 'source' => 'direct']);

    expect(SyncEvent::count())->toBe(0);
    Http::assertNothingSent();
});

test('a failed push is marked retry required and can be retried', function () {
    connectChannel();
    $this->suitescapeStatus = 503;

    $this->put("/room-types/{$this->queen->id}/rate", ['base_rate' => '3500'])->assertSessionHasNoErrors();

    $event = SyncEvent::sole();
    expect($event->status)->toBe(SyncStatus::RetryRequired)
        ->and($event->attempts)->toBe(1)
        ->and($event->last_error)->toContain('503');

    $this->get('/channel-manager')->assertInertia(fn (Assert $page) => $page
        ->where('sync_events.0.reference', $event->reference)
        ->where('sync_events.0.event', 'rate.updated')
        ->where('sync_events.0.room_type', 'Deluxe Queen')
        ->where('sync_events.0.status', 'retry_required'));

    $this->suitescapeStatus = 200;
    $this->post("/sync-events/{$event->id}/retry")->assertSessionHasNoErrors();

    expect($event->fresh()->status)->toBe(SyncStatus::Synced)
        ->and($event->fresh()->attempts)->toBe(2);
});

test('failed pushes back off after 1, 5 and 15 minutes, then wait for a manual retry', function () {
    connectChannel();
    $this->suitescapeStatus = 503;
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Pending, 'job_token' => 'chain-1']);

    foreach ([60, 300, 900] as $delay) {
        $job = (new PushSyncEvent($event, 'chain-1'))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);
        $job->assertReleased($delay);
    }

    $job = (new PushSyncEvent($event, 'chain-1'))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);
    $job->assertNotReleased();

    expect($event->fresh()->attempts)->toBe(4)
        ->and($event->fresh()->status)->toBe(SyncStatus::RetryRequired);
});

test('a queued push is not sent once the channel is disabled or the type unmapped', function (Closure $change, string $error) {
    connectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Pending, 'job_token' => 'chain-1']);
    $change($this);

    PushSyncEvent::dispatchSync($event, 'chain-1');

    Http::assertNothingSent();
    expect($event->fresh()->status)->toBe(SyncStatus::RetryRequired)
        ->and($event->fresh()->last_error)->toBe($error);
})->with([
    'disabled' => [fn () => ChannelSetting::current()->update(['enabled' => false]), 'The Suitescape PH channel is disabled.'],
    'unmapped' => [fn ($t) => $t->queen->updateQuietly(['listing_id' => null]), 'The room type is no longer mapped to a Suitescape PH listing.'],
]);

test('a synced event is never marked failed by a late attempt', function () {
    connectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Synced, 'job_token' => 'chain-1']);
    $this->suitescapeStatus = 503;

    PushSyncEvent::dispatchSync($event, 'chain-1');

    expect($event->fresh()->status)->toBe(SyncStatus::Synced);
    Http::assertNothingSent();
});

test('a job that fails outside the push leaves the event retryable', function () {
    connectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Pending, 'job_token' => 'chain-1']);

    (new PushSyncEvent($event, 'chain-2'))->failed(new RuntimeException('Stale chain'));
    expect($event->fresh()->status)->toBe(SyncStatus::Pending);

    (new PushSyncEvent($event, 'chain-1'))->failed(new RuntimeException('SQLSTATE[HY000] Worker died on db-internal-3'));

    // Internal error details are logged, never stored where the page and the API show them.
    expect($event->fresh()->status)->toBe(SyncStatus::RetryRequired)
        ->and($event->fresh()->last_error)->toBe('The sync job failed.');
});

test('an undecryptable API key disables syncing without breaking bookings', function () {
    connectChannel();
    DB::table('channel_settings')->update(['api_key' => 'not-encrypted']);

    $this->post('/reservations', ['guest_name' => 'Juan Cruz', 'room_id' => $this->room101->id, 'check_in' => '2026-11-28', 'check_out' => '2026-11-29', 'source' => 'direct'])
        ->assertSessionHasNoErrors();

    expect(Reservation::count())->toBe(1)->and(SyncEvent::count())->toBe(0);
});

test('an older job chain stands down after a manual retry', function () {
    connectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Pending, 'job_token' => 'chain-2']);

    PushSyncEvent::dispatchSync($event, 'chain-1');

    Http::assertNothingSent();
    expect($event->fresh()->attempts)->toBe(0);
});

test('the channel manager still loads and saves after the API key becomes undecryptable', function () {
    connectChannel();
    DB::table('channel_settings')->update(['api_key' => 'not-encrypted']);

    $this->get('/channel-manager')->assertOk()->assertInertia(fn (Assert $page) => $page->where('settings.api_key_set', false));

    $this->put('/channel-manager/settings', ['base_url' => 'https://suitescape.test', 'api_key' => 'new-key', 'webhook_secret' => '', 'enabled' => true])
        ->assertSessionHasNoErrors();

    expect(ChannelSetting::current()->api_key)->toBe('new-key');
});

test('failed syncs stay listed even behind many newer events', function () {
    connectChannel();
    $failed = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired]);
    foreach (range(1, 55) as $i) {
        SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Synced]);
    }

    $this->get('/channel-manager')->assertInertia(fn (Assert $page) => $page
        ->has('sync_events', 51)
        ->where('sync_events.0.id', $failed->id));
});

test('closing the business date re-pushes availability for mapped room types', function () {
    connectChannel();

    $this->post('/night-audit/close', ['business_date' => '2026-11-26'])->assertSessionHasNoErrors();

    $event = SyncEvent::sole();
    expect($event->event->value)->toBe('availability.updated')
        ->and($event->room_type_id)->toBe($this->queen->id)
        ->and(collect(sentTo('SSP-DQ/availability'))->last()['start_date'])->toBe('2026-11-27');
});

test('a queue failure does not fail the booking and leaves the sync retryable', function () {
    connectChannel();
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('jobs table unavailable'));

    $this->post('/reservations', ['guest_name' => 'Juan Cruz', 'room_id' => $this->room101->id, 'check_in' => '2026-11-28', 'check_out' => '2026-11-29', 'source' => 'direct'])
        ->assertSessionHasNoErrors();

    expect(Reservation::count())->toBe(1)
        ->and(SyncEvent::sole()->status)->toBe(SyncStatus::RetryRequired)
        ->and(SyncEvent::sole()->last_error)->toBe('The sync could not be queued.');
});

test('a pending sync whose job was lost can be retried once stale', function () {
    connectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::Pending, 'job_token' => 'lost']);

    $this->post("/sync-events/{$event->id}/retry")->assertSessionHasErrors('sync_event');

    $this->travel(16)->minutes();
    $this->get('/channel-manager')->assertInertia(fn (Assert $page) => $page->where('sync_events.0.retryable', true));
    $this->post("/sync-events/{$event->id}/retry")->assertSessionHasNoErrors();

    expect($event->fresh()->status)->toBe(SyncStatus::Synced);
});

test('retrying requires the channel to be enabled', function () {
    connectChannel();
    $event = SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired]);
    ChannelSetting::current()->update(['enabled' => false]);

    $this->post("/sync-events/{$event->id}/retry")->assertSessionHasErrors('sync_event');

    expect($event->fresh()->status)->toBe(SyncStatus::RetryRequired);
});

test('only failed syncs can be retried', function () {
    connectChannel();
    $this->put("/room-types/{$this->queen->id}/rate", ['base_rate' => '3500']);

    $this->post('/sync-events/'.SyncEvent::sole()->id.'/retry')->assertSessionHasErrors('sync_event');
});

test('failed syncs appear under needs attention for managers only', function () {
    connectChannel();
    $this->suitescapeStatus = 500;
    $this->put("/room-types/{$this->queen->id}/rate", ['base_rate' => '3500']);
    $reference = SyncEvent::sole()->reference;

    $this->get('/overview')->assertInertia(fn (Assert $page) => $page->where('attention', [
        ['label' => "Suitescape PH sync {$reference} (rate.updated) needs a retry", 'href' => '/channel-manager'],
    ]));

    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]))
        ->get('/overview')
        ->assertInertia(fn (Assert $page) => $page->where('attention', []));
});

test('the fake Suitescape server accepts pushes and simulates failures', function () {
    $body = ['reference' => 'SYNC-000001', 'currency' => 'PHP', 'base_rate' => '3200.00'];

    $this->putJson('/fake-suitescape/v1/listings/SSP-DQ/rate', $body, ['Authorization' => 'Bearer any'])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'reference' => 'SYNC-000001']);

    $this->putJson('/fake-suitescape/v1/listings/FAIL-DQ/availability', $body, ['Authorization' => 'Bearer any'])
        ->assertStatus(503);

    $this->putJson('/fake-suitescape/v1/listings/SSP-DQ/rate', $body)->assertUnauthorized();
});

test('the channel manager is manager only', function (string $method, string $path) {
    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]))
        ->{$method}($path)
        ->assertForbidden();
})->with([
    ['get', '/channel-manager'],
    ['put', '/channel-manager/settings'],
]);

test('the seeder connects the channel to the fake server', function () {
    Room::query()->delete();
    RoomType::query()->delete();
    User::query()->delete();
    Http::fake();

    $this->seed();

    $settings = ChannelSetting::current();
    expect($settings->enabled)->toBeTrue()
        ->and($settings->base_url)->toBe(rtrim(config('app.url'), '/').'/fake-suitescape')
        ->and(RoomType::whereNotNull('listing_id')->pluck('name')->sort()->values()->all())->toBe(['Deluxe Queen', 'Premier Twin'])
        ->and(SyncEvent::count())->toBe(0);
});
