<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager', 'email' => 'manager@harborlight.test']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores', 'email' => 'reception@harborlight.test']);
    $this->actingAs($this->manager);
});

test('the staff page lists staff and what each role can access', function () {
    $this->clerk->update(['deactivated_at' => now()]);

    $this->get('/staff')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff')
            ->where('staff', [
                ['id' => $this->manager->id, 'name' => 'Hotel Manager', 'email' => 'manager@harborlight.test', 'role' => 'manager', 'active' => true, 'is_self' => true],
                ['id' => $this->clerk->id, 'name' => 'Mika Flores', 'email' => 'reception@harborlight.test', 'role' => 'receptionist', 'active' => false, 'is_self' => false],
            ])
            ->where('roles', [
                ['value' => 'manager', 'label' => 'Manager', 'access' => 'All modules'],
                ['value' => 'receptionist', 'label' => 'Receptionist', 'access' => 'Overview, Reservations, Housekeeping (view only), Guests, Cashiering'],
                ['value' => 'housekeeper', 'label' => 'Housekeeper', 'access' => 'Housekeeping'],
            ]));
});

test('a manager can add a staff member with an initial password', function () {
    $this->post('/staff', ['name' => 'Ben Santos', 'email' => 'ben@harborlight.test', 'role' => 'housekeeper', 'password' => 'temporary-pass-1'])
        ->assertSessionHasNoErrors();

    $ben = User::where('email', 'ben@harborlight.test')->sole();
    expect($ben->role)->toBe(Role::Housekeeper)
        ->and(Hash::check('temporary-pass-1', $ben->password))->toBeTrue()
        ->and($ben->deactivated_at)->toBeNull()
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager added Ben Santos as housekeeper.');
});

test('invalid new staff are rejected', function (array $payload, string $field) {
    $this->post('/staff', [...['name' => 'Ben Santos', 'email' => 'ben@harborlight.test', 'role' => 'housekeeper', 'password' => 'temporary-pass-1'], ...$payload])
        ->assertSessionHasErrors($field);

    expect(User::count())->toBe(2);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'bad email' => [['email' => 'nope'], 'email'],
    'email taken' => [['email' => 'reception@harborlight.test'], 'email'],
    'unknown role' => [['role' => 'owner'], 'role'],
    'short password' => [['password' => 'short'], 'password'],
]);

test('a manager can change another staff member role', function () {
    $this->put("/staff/{$this->clerk->id}/role", ['role' => 'housekeeper'])->assertSessionHasNoErrors();

    expect($this->clerk->fresh()->role)->toBe(Role::Housekeeper)
        ->and(ActivityLog::pluck('description')->last())->toBe("Hotel Manager changed Mika Flores's role from receptionist to housekeeper.");
});

test('a manager can deactivate and reactivate staff', function () {
    $this->post("/staff/{$this->clerk->id}/deactivate")->assertSessionHasNoErrors();
    expect($this->clerk->fresh()->deactivated_at)->not->toBeNull();

    $this->post("/staff/{$this->clerk->id}/reactivate")->assertSessionHasNoErrors();
    expect($this->clerk->fresh()->deactivated_at)->toBeNull()
        ->and(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager deactivated Mika Flores.', 'Hotel Manager reactivated Mika Flores.']);
});

test('a manager cannot demote or deactivate themselves', function () {
    $this->put("/staff/{$this->manager->id}/role", ['role' => 'receptionist'])->assertSessionHasErrors('staff');
    $this->post("/staff/{$this->manager->id}/deactivate")->assertSessionHasErrors('staff');

    expect($this->manager->fresh()->role)->toBe(Role::Manager)
        ->and($this->manager->fresh()->deactivated_at)->toBeNull()
        ->and(ActivityLog::count())->toBe(0);
});

test('the last active manager cannot be demoted, deactivated or deleted', function () {
    $other = User::factory()->create(['role' => Role::Manager, 'name' => 'Second Manager']);

    $this->put("/staff/{$other->id}/role", ['role' => 'receptionist'])->assertSessionHasNoErrors();

    $this->actingAs($other->fresh())->put("/staff/{$this->manager->id}/role", ['role' => 'receptionist'])->assertForbidden();

    $third = User::factory()->create(['role' => Role::Manager]);
    $this->actingAs($third)->post("/staff/{$this->manager->id}/deactivate")->assertSessionHasNoErrors();
    $this->actingAs($third)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('staff');

    expect($third->fresh())->not->toBeNull();
});

test('an impossible date filter is ignored', function () {
    $this->get('/staff/activity?date=2026-02-31')->assertInertia(fn (Assert $page) => $page->where('filters.date', null));
});

test('deactivated housekeepers are not offered for room assignment', function () {
    User::factory()->create(['role' => Role::Housekeeper, 'name' => 'Active Housekeeper']);
    $gone = User::factory()->create(['role' => Role::Housekeeper, 'name' => 'Gone Housekeeper', 'deactivated_at' => now()]);
    $room = Room::factory()->create();

    $this->get('/housekeeping')->assertInertia(fn (Assert $page) => $page->has('housekeepers', 1)->where('housekeepers.0.name', 'Active Housekeeper'));
    $this->put("/rooms/{$room->id}/housekeeper", ['housekeeper_id' => $gone->id])->assertSessionHasErrors('housekeeper_id');
});

test('deactivating or moving a housekeeper unassigns their rooms', function () {
    $liza = User::factory()->create(['role' => Role::Housekeeper]);
    $ben = User::factory()->create(['role' => Role::Housekeeper]);
    $room1 = Room::factory()->create(['housekeeper_id' => $liza->id]);
    $room2 = Room::factory()->create(['housekeeper_id' => $ben->id]);

    $this->post("/staff/{$liza->id}/deactivate")->assertSessionHasNoErrors();
    $this->put("/staff/{$ben->id}/role", ['role' => 'receptionist'])->assertSessionHasNoErrors();

    expect($room1->fresh()->housekeeper_id)->toBeNull()->and($room2->fresh()->housekeeper_id)->toBeNull();
});

test('deactivated staff cannot sign in', function () {
    $this->clerk->update(['deactivated_at' => now()]);
    auth()->logout();

    $this->post('/login', ['email' => 'reception@harborlight.test', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'This account has been deactivated.']);

    $this->assertGuest();
});

test('a deactivated user submitting a form is sent to the login page with a 303', function () {
    $this->clerk->update(['deactivated_at' => now()]);

    $this->actingAs($this->clerk)->post('/reservations', ['guest_name' => 'X'])->assertStatus(303)->assertRedirect('/login');
});

test('the activity log is paginated 50 per page', function () {
    foreach (range(1, 55) as $i) {
        ActivityLog::record($this->manager, "Entry {$i}");
    }

    $this->get('/staff/activity')->assertInertia(fn (Assert $page) => $page->has('entries.data', 50));
    $this->get('/staff/activity?page=2')->assertInertia(fn (Assert $page) => $page->has('entries.data', 5));
});

test('a signed-in user who is deactivated is signed out on their next request', function () {
    $this->actingAs($this->clerk)->get('/overview')->assertOk();
    $this->clerk->update(['deactivated_at' => now()]);

    $this->actingAs($this->clerk)->get('/overview')->assertRedirect('/login');

    $this->assertGuest();
});

test('the activity log lists entries newest first and can be filtered', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-25 09:00', 'Asia/Manila'));
    ActivityLog::record($this->clerk, 'Mika Flores created a reservation.');
    Carbon::setTestNow(Carbon::parse('2026-11-26 08:30', 'Asia/Manila'));
    ActivityLog::record($this->manager, 'Hotel Manager changed a rate.');
    Carbon::setTestNow(Carbon::parse('2026-11-26 23:30', 'Asia/Manila'));
    ActivityLog::record(null, 'Suitescape PH reservation received for Daniel Cruz.');

    $this->get('/staff/activity')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('activity-log')
            ->where('entries.data.0.description', 'Suitescape PH reservation received for Daniel Cruz.')
            ->where('entries.data.0.actor', null)
            ->where('entries.data.1.actor', 'Hotel Manager')
            ->where('entries.data.2.description', 'Mika Flores created a reservation.')
            ->where('entries.data.2.time', Carbon::parse('2026-11-25 09:00', 'Asia/Manila')->toIso8601String())
            ->where('staff', [
                ['id' => $this->manager->id, 'name' => 'Hotel Manager'],
                ['id' => $this->clerk->id, 'name' => 'Mika Flores'],
            ]));

    $this->get('/staff/activity?date=2026-11-26')
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 2)->where('filters.date', '2026-11-26'));

    $this->get("/staff/activity?user={$this->clerk->id}")
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1)->where('entries.data.0.actor', 'Mika Flores'));

    $this->get('/staff/activity?date=garbage&user[]=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 3)->where('filters', ['date' => null, 'user' => null]));
});

test('staff management is manager only', function (string $method, string $path) {
    $this->actingAs($this->clerk)->{$method}(str_replace('{id}', (string) $this->clerk->id, $path))->assertForbidden();
})->with([
    ['get', '/staff'],
    ['post', '/staff'],
    ['put', '/staff/{id}/role'],
    ['post', '/staff/{id}/deactivate'],
    ['post', '/staff/{id}/reactivate'],
    ['get', '/staff/activity'],
]);
