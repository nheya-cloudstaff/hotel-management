<?php

use App\Enums\FolioEntryType;
use App\Enums\InventoryStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\DailyReport;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $this->rooms = collect(['101', '102', '103', '201'])->mapWithKeys(fn ($n) => [$n => Room::factory()->for($this->queen)->create(['number' => $n, 'readiness' => RoomReadiness::Clean])]);
    Sanctum::actingAs($this->manager);
});

function apiAuditStay(Room $room, string $guest, string $in, string $out, ReservationStatus $status): Reservation
{
    $stay = Reservation::factory()->for($room)->for(Guest::factory()->create(['name' => $guest]))
        ->create(['check_in' => $in, 'check_out' => $out, 'status' => $status]);
    $stay->postRoomCharge();

    return $stay;
}

test('the overview has kpis, the front desk queue and what needs attention', function () {
    $arrival = apiAuditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);
    $this->rooms['102']->update(['readiness' => RoomReadiness::Dirty]);
    apiAuditStay($this->rooms['101'], 'In House', '2026-11-25', '2026-11-28', ReservationStatus::CheckedIn);
    SyncEvent::create(['event' => SyncEventType::Rate, 'room_type_id' => $this->queen->id, 'status' => SyncStatus::RetryRequired]);

    $this->getJson('/api/v1/overview')
        ->assertOk()
        ->assertJsonPath('data.kpis.in_house', 1)
        ->assertJsonPath('data.kpis.arrivals_due', 1)
        ->assertJsonPath('data.queue.0.id', $arrival->id)
        ->assertJsonPath('data.queue.0.type', 'arrival')
        ->assertJsonPath('data.attention.0.label', 'Room 102 is dirty — Paolo Reyes arrives today')
        ->assertJsonCount(2, 'data.attention');

    Sanctum::actingAs(User::factory()->create(['role' => Role::Receptionist]));
    $this->getJson('/api/v1/overview')->assertOk()->assertJsonCount(1, 'data.attention');
});

test('the night audit shows pending stays and what blocks the close', function () {
    $departure = apiAuditStay($this->rooms['201'], 'Andrea Lim', '2026-11-24', '2026-11-26', ReservationStatus::CheckedIn);
    $arrival = apiAuditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);

    $this->getJson('/api/v1/night-audit')
        ->assertOk()
        ->assertJsonPath('data', [
            'business_date' => '2026-11-26',
            'departures' => [['id' => $departure->id, 'guest' => 'Andrea Lim', 'room' => '201']],
            'arrivals' => [['id' => $arrival->id, 'guest' => 'Paolo Reyes', 'room' => '102']],
            'blockers' => ['Andrea Lim (room 201) has not checked out.', 'Paolo Reyes (room 102) has not checked in.'],
        ]);
});

test('closing the business date saves the report, moves the date and syncs inventory and the channel', function () {
    $stay = apiAuditStay($this->rooms['101'], 'In House', '2026-11-25', '2026-11-28', ReservationStatus::CheckedIn);
    $stay->folioEntries()->create(['type' => FolioEntryType::Payment, 'description' => 'Cash payment', 'amount' => 150000, 'method' => PaymentMethod::Cash]);
    WorkOrder::factory()->for($this->rooms['103'])->create(['out_of_service_from' => '2026-11-27', 'out_of_service_through' => '2026-11-27']);
    Queue::fake();
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);

    $this->postJson('/api/v1/night-audit/close', ['business_date' => '2026-11-26'])
        ->assertOk()
        ->assertJsonPath('data.business_date', '2026-11-27')
        ->assertJsonPath('data.report.business_date', '2026-11-26')
        ->assertJsonPath('data.report.status', 'closed')
        ->assertJsonPath('data.report.rooms_occupied', 1)
        ->assertJsonPath('data.report.payments_taken', ['amount' => 150000, 'formatted' => '₱1,500.00']);

    expect(Property::current()->business_date->toDateString())->toBe('2026-11-27')
        ->and(DailyReport::count())->toBe(1)
        ->and($this->rooms['103']->fresh()->inventory_status)->toBe(InventoryStatus::OutOfService)
        ->and(SyncEvent::where('room_type_id', $this->queen->id)->count())->toBe(1)
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager closed business date Nov 26, 2026.');
});

test('the close is refused while stays are pending or the date is stale', function () {
    apiAuditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);

    $this->postJson('/api/v1/night-audit/close', ['business_date' => '2026-11-26'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.close', ['Paolo Reyes (room 102) has not checked in.']);

    $this->postJson('/api/v1/night-audit/close', ['business_date' => '2026-11-25'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['close' => 'This business date has already been closed.']);

    $this->postJson('/api/v1/night-audit/close', [])->assertUnprocessable()->assertJsonValidationErrors('business_date');

    expect(Property::current()->business_date->toDateString())->toBe('2026-11-26')
        ->and(DailyReport::count())->toBe(0);
});

test('an arrival due today can be marked no-show', function () {
    $arrival = apiAuditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);

    $this->postJson("/api/v1/reservations/{$arrival->id}/no-show")
        ->assertOk()
        ->assertJsonPath('data.status', 'no_show')
        ->assertJsonPath('data.balance.amount', 0);

    expect(ActivityLog::pluck('description')->last())->toBe('Hotel Manager marked Paolo Reyes (room 102) as a no-show.');
});

test('only confirmed arrivals due today can be marked no-show', function () {
    $later = apiAuditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-27', '2026-11-28', ReservationStatus::Confirmed);

    $this->postJson("/api/v1/reservations/{$later->id}/no-show")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reservation' => 'Only arrivals due today can be marked no-show.']);

    expect($later->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

test('closed daily reports are listed newest first and shown by date', function () {
    DailyReport::factory()->create(['business_date' => '2026-11-24', 'payments_taken' => 100]);
    DailyReport::factory()->create(['business_date' => '2026-11-25', 'rooms_occupied' => 3, 'payments_taken' => 250050]);

    $this->getJson('/api/v1/reports/daily')
        ->assertOk()
        ->assertJsonPath('data.0.business_date', '2026-11-25')
        ->assertJsonPath('data.0.rooms_occupied', 3)
        ->assertJsonPath('data.0.payments_taken', ['amount' => 250050, 'formatted' => '₱2,500.50'])
        ->assertJsonPath('data.1.business_date', '2026-11-24')
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/v1/reports/daily/2026-11-25')->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.rooms_occupied', 3);
    $this->getJson('/api/v1/reports/daily/2026-11-26')->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.business_date', '2026-11-26');
    $this->getJson('/api/v1/reports/daily/2026-11-01')->assertNotFound();
    $this->getJson('/api/v1/reports/daily/2026-02-31')->assertNotFound();
});

test('a daily report exports to the same csv as the web', function () {
    DailyReport::factory()->create(['business_date' => '2026-11-25', 'physical_rooms' => 4, 'sellable_rooms' => 4, 'rooms_occupied' => 2, 'arrivals' => 1, 'departures' => 1, 'payments_taken' => 250050]);

    $api = $this->get('/api/v1/reports/daily/2026-11-25/export')->assertOk();
    $web = $this->actingAs($this->manager)->get('/reports/export?date=2026-11-25')->assertOk();

    expect($api->headers->get('content-type'))->toStartWith('text/csv')
        ->and($api->headers->get('content-disposition'))->toContain('daily-report-2026-11-25.csv')
        ->and($api->streamedContent())->toBe($web->streamedContent())
        ->and($api->streamedContent())->toContain('Payments taken,2500.50');

    $this->get('/api/v1/reports/daily/2026-11-01/export')->assertNotFound();
});

test('housekeepers cannot read the overview', function () {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Housekeeper]));

    $this->getJson('/api/v1/overview')->assertForbidden();
});

test('night audit and reports are manager only', function (Role $role, string $method, string $path) {
    Sanctum::actingAs(User::factory()->create(['role' => $role]));
    $arrival = apiAuditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);

    $this->json($method, str_replace('{id}', (string) $arrival->id, $path), ['business_date' => '2026-11-26'])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($arrival->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(Property::current()->business_date->toDateString())->toBe('2026-11-26');
})->with(function () {
    $cases = [];
    foreach ([Role::Receptionist, Role::Housekeeper] as $role) {
        foreach ([['GET', '/api/v1/night-audit'], ['POST', '/api/v1/night-audit/close'], ['POST', '/api/v1/reservations/{id}/no-show'], ['GET', '/api/v1/reports/daily'], ['GET', '/api/v1/reports/daily/2026-11-26'], ['GET', '/api/v1/reports/daily/2026-11-26/export']] as [$method, $path]) {
            $cases["{$role->value} {$method} {$path}"] = [$role, $method, $path];
        }
    }

    return $cases;
});
