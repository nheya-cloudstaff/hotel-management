<?php

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Enums\SyncStatus;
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
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'key', 'webhook_secret' => 'hook-secret', 'enabled' => true]);
    Http::fake(['suitescape.test/*' => Http::response(['status' => 'ok'])]);

    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);
    $this->room101 = Room::factory()->for($this->queen)->create(['number' => '101']);
    $this->room102 = Room::factory()->for($this->queen)->create(['number' => '102']);
});

function inbound(string $type, array $reservation = [], ?string $eventId = null, ?string $signature = null): TestResponse
{
    $body = json_encode([
        'event_id' => $eventId ?? 'evt-'.uniqid(),
        'type' => "reservation.{$type}",
        'reservation' => [
            'external_reference' => 'SSP-RES-1001',
            'listing_id' => 'SSP-DQ',
            'guest_name' => 'Daniel Cruz',
            'check_in' => '2026-11-27',
            'check_out' => '2026-11-30',
            ...$reservation,
        ],
    ]);

    return test()->call('POST', '/webhooks/suitescape', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SUITESCAPE_SIGNATURE' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 'hook-secret'),
    ], content: $body);
}

test('a created event books the first free room of the mapped type with source Suitescape PH', function () {
    Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-28', 'check_out' => '2026-11-29']);
    SyncEvent::query()->delete();

    inbound('created')->assertOk()->assertJson(['status' => 'synced']);

    $reservation = Reservation::where('external_reference', 'SSP-RES-1001')->sole();
    expect($reservation->room_id)->toBe($this->room102->id)
        ->and($reservation->source)->toBe(BookingSource::Suitescape)
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->guest->name)->toBe('Daniel Cruz')
        ->and($reservation->balance())->toBe(960000)
        ->and(ActivityLog::pluck('description')->all())->toContain('Suitescape PH reservation received for Daniel Cruz (room 102, Nov 27 – Nov 30).');

    $event = SyncEvent::where('direction', 'inbound')->sole();
    expect($event->event->value)->toBe('reservation.created')
        ->and($event->status)->toBe(SyncStatus::Synced)
        ->and($event->external_reference)->toBe('SSP-RES-1001')
        ->and($event->room_type_id)->toBe($this->queen->id);
});

test('repeating an event or a known reference never creates duplicates', function () {
    inbound('created', eventId: 'evt-1')->assertOk();
    inbound('created', eventId: 'evt-1')->assertOk()->assertJson(['status' => 'duplicate']);
    inbound('created', eventId: 'evt-2')->assertOk()->assertJson(['status' => 'duplicate']);

    expect(Reservation::count())->toBe(1)
        ->and(SyncEvent::where('direction', 'inbound')->count())->toBe(2);
});

test('bad or missing signatures are rejected', function (?string $signature) {
    inbound('created', signature: $signature ?? '')->assertUnauthorized();

    expect(Reservation::count())->toBe(0)->and(SyncEvent::count())->toBe(0);
})->with([
    'wrong secret' => ['sha256='.hash_hmac('sha256', 'x', 'wrong')],
    'missing' => [null],
    'no prefix' => ['abc'],
]);

test('a disabled channel refuses webhooks', function () {
    ChannelSetting::current()->update(['enabled' => false]);

    inbound('created')->assertStatus(503);

    expect(Reservation::count())->toBe(0);
});

test('malformed payloads are rejected', function () {
    inbound('created', ['check_out' => '2026-11-26'])->assertStatus(422);
    inbound('exploded')->assertStatus(422);

    expect(Reservation::count())->toBe(0);
});

test('a conflict is recorded as retry required instead of overbooking', function (Closure $setup, string $error) {
    $setup($this);

    inbound('created')->assertStatus(409)->assertJson(['status' => 'retry_required']);

    $event = SyncEvent::where('direction', 'inbound')->sole();
    expect(Reservation::where('external_reference', 'SSP-RES-1001')->exists())->toBeFalse()
        ->and($event->status)->toBe(SyncStatus::RetryRequired)
        ->and($event->last_error)->toBe($error);
})->with([
    'no free room' => [function ($t) {
        Reservation::factory()->for($t->room101)->create(['check_in' => '2026-11-27', 'check_out' => '2026-11-28']);
        WorkOrder::factory()->for($t->room102)->create(['out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-29']);
    }, 'No Deluxe Queen room is free for Nov 27 – Nov 30.'],
    'unmapped listing' => [fn ($t) => $t->queen->updateQuietly(['listing_id' => 'SSP-OTHER']), 'Listing SSP-DQ is not mapped to a room type.'],
]);

test('retry sync re-processes a conflicted inbound event once a room is free', function () {
    $blocker = Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-27', 'check_out' => '2026-11-28']);
    $order = WorkOrder::factory()->for($this->room102)->create(['out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-29']);
    inbound('created')->assertStatus(409);
    $event = SyncEvent::where('direction', 'inbound')->sole();

    $order->update(['closed_at' => now()]);
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->post("/sync-events/{$event->id}/retry")->assertSessionHasNoErrors();

    expect($event->fresh()->status)->toBe(SyncStatus::Synced)
        ->and(Reservation::where('external_reference', 'SSP-RES-1001')->sole()->room_id)->toBe($this->room102->id);
});

test('a modified event changes dates and keeps the room when it still fits', function () {
    inbound('created');
    $reservation = Reservation::where('external_reference', 'SSP-RES-1001')->sole();

    inbound('modified', ['check_out' => '2026-12-01', 'guest_name' => 'Daniel M. Cruz'])->assertOk();

    $reservation->refresh();
    expect($reservation->room_id)->toBe($this->room101->id)
        ->and($reservation->check_out->toDateString())->toBe('2026-12-01')
        ->and($reservation->balance())->toBe(1280000)
        ->and(Guest::find($reservation->guest_id)->name)->toBe('Daniel M. Cruz')
        ->and(ActivityLog::pluck('description')->last())->toBe('Suitescape PH reservation updated for Daniel M. Cruz (room 101, Nov 27 – Dec 1).');
});

test('a modified event moves to another free room when its room is taken', function () {
    inbound('created');
    Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-02']);

    inbound('modified', ['check_out' => '2026-12-01'])->assertOk();

    expect(Reservation::where('external_reference', 'SSP-RES-1001')->sole()->room_id)->toBe($this->room102->id);
});

test('modifying or cancelling a checked-in stay is a conflict', function (string $type) {
    inbound('created');
    Reservation::where('external_reference', 'SSP-RES-1001')->update(['status' => ReservationStatus::CheckedIn]);

    inbound($type, ['check_out' => '2026-12-01'])->assertStatus(409);

    expect(SyncEvent::where('direction', 'inbound')->latest('id')->first()->last_error)
        ->toStartWith('Reservation SSP-RES-1001: Only');
})->with(['modified', 'cancelled']);

test('conflicts and duplicates are written to the activity log too', function () {
    inbound('modified')->assertStatus(409);
    inbound('created', eventId: 'evt-a');
    inbound('created', eventId: 'evt-b');

    expect(ActivityLog::pluck('description')->all())->toContain(
        'Suitescape PH reservation.modified for Daniel Cruz (SSP-RES-1001) needs a retry: Reservation SSP-RES-1001 is not known.',
        'Suitescape PH reservation.created for Daniel Cruz (SSP-RES-1001) was already applied.',
    );
});

test('a redelivered event that was not applied reports retry required, not duplicate', function () {
    inbound('modified', eventId: 'evt-x')->assertStatus(409);

    inbound('modified', eventId: 'evt-x')->assertStatus(409)->assertJson(['status' => 'retry_required']);
});

test('an inbound booking may start on the day another stay checks out', function () {
    Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-25', 'check_out' => '2026-11-27']);
    Reservation::factory()->for($this->room102)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-02']);

    inbound('created')->assertOk();

    expect(Reservation::where('external_reference', 'SSP-RES-1001')->sole()->room_id)->toBe($this->room101->id);
});

test('retrying an older conflicted event does not overwrite a newer applied one', function () {
    inbound('created');
    $blocker = Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-05']);
    Reservation::factory()->for($this->room102)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-05']);
    inbound('modified', ['check_out' => '2026-12-03'], eventId: 'evt-old')->assertStatus(409);
    inbound('modified', ['check_out' => '2026-11-29'], eventId: 'evt-new')->assertOk();
    $blocker->update(['status' => ReservationStatus::Cancelled]);

    $old = SyncEvent::where('external_event_id', 'evt-old')->sole();
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->post("/sync-events/{$old->id}/retry");

    expect(Reservation::where('external_reference', 'SSP-RES-1001')->sole()->check_out->toDateString())->toBe('2026-11-29')
        ->and($old->fresh()->status)->toBe(SyncStatus::Synced);
});

test('a retried change that a newer cancellation overtook settles as superseded', function () {
    inbound('created');
    Reservation::factory()->for($this->room101)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-05']);
    Reservation::factory()->for($this->room102)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-05']);
    inbound('modified', ['check_out' => '2026-12-03'], eventId: 'evt-old')->assertStatus(409);
    inbound('cancelled', eventId: 'evt-cancel')->assertOk();

    $old = SyncEvent::where('external_event_id', 'evt-old')->sole();
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->post("/sync-events/{$old->id}/retry");

    expect($old->fresh()->status)->toBe(SyncStatus::Synced)
        ->and(Reservation::where('external_reference', 'SSP-RES-1001')->sole()->status)->toBe(ReservationStatus::Cancelled);
});

test('a cancelled event cancels the stay and removes its room charge', function () {
    inbound('created');

    inbound('cancelled')->assertOk();

    $reservation = Reservation::where('external_reference', 'SSP-RES-1001')->sole();
    expect($reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->balance())->toBe(0)
        ->and(ActivityLog::pluck('description')->last())->toBe('Suitescape PH reservation cancelled for Daniel Cruz (room 101).');
});

test('modifying or cancelling an unknown reference is a conflict', function (string $type) {
    inbound($type)->assertStatus(409);

    expect(SyncEvent::sole()->last_error)->toBe('Reservation SSP-RES-1001 is not known.');
})->with(['modified', 'cancelled']);

test('an inbound booking pushes the new availability back out', function () {
    inbound('created');

    expect(Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/v1/listings/SSP-DQ/availability')))->not->toBeEmpty();
});

test('inbound events appear in the sync activity', function () {
    inbound('created');

    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get('/channel-manager')
        ->assertInertia(fn ($page) => $page
            // Newest first: the availability push the booking triggered, then the inbound event itself.
            ->where('sync_events.0.event', 'availability.updated')
            ->where('sync_events.1.event', 'reservation.created')
            ->where('sync_events.1.reference', 'SSP-RES-1001')
            ->where('sync_events.1.direction', 'inbound'));
});

test('the sample command signs and posts an event to the webhook', function () {
    Http::fake(['*/webhooks/suitescape' => Http::response(['status' => 'synced'])]);

    $this->artisan('suitescape:send-sample', ['type' => 'created', '--listing' => 'SSP-DQ'])->assertSuccessful();

    Http::assertSent(function (Request $request) {
        return str_ends_with($request->url(), '/webhooks/suitescape')
            && $request->header('X-Suitescape-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), 'hook-secret')
            && $request['type'] === 'reservation.created'
            && $request['reservation']['listing_id'] === 'SSP-DQ';
    });
});
