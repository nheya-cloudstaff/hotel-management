<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26', 'timezone' => 'Asia/Manila']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager', 'email' => 'manager@harborlight.test']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores', 'email' => 'reception@harborlight.test']);
    Sanctum::actingAs($this->manager);
});

test('staff are listed with what each role can access', function () {
    $this->clerk->update(['deactivated_at' => now()]);

    $this->getJson('/api/v1/staff')
        ->assertOk()
        ->assertJsonPath('data', [
            ['id' => $this->manager->id, 'name' => 'Hotel Manager', 'email' => 'manager@harborlight.test', 'role' => 'manager', 'active' => true, 'is_self' => true],
            ['id' => $this->clerk->id, 'name' => 'Mika Flores', 'email' => 'reception@harborlight.test', 'role' => 'receptionist', 'active' => false, 'is_self' => false],
        ])
        ->assertJsonPath('roles.1', ['value' => 'receptionist', 'label' => 'Receptionist', 'access' => 'Overview, Reservations, Housekeeping (view only), Guests, Cashiering']);
});

test('a manager adds a staff member with an initial password', function () {
    $this->postJson('/api/v1/staff', ['name' => 'Ben Santos', 'email' => 'ben@harborlight.test', 'role' => 'housekeeper', 'password' => 'temporary-pass-1'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Ben Santos')
        ->assertJsonPath('data.role', 'housekeeper')
        ->assertJsonPath('data.active', true)
        ->assertJsonMissingPath('data.password');

    $ben = User::where('email', 'ben@harborlight.test')->sole();
    expect(Hash::check('temporary-pass-1', $ben->password))->toBeTrue()
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager added Ben Santos as housekeeper.');
});

test('invalid new staff are rejected', function (array $payload, string $field) {
    $this->postJson('/api/v1/staff', [...['name' => 'Ben Santos', 'email' => 'ben@harborlight.test', 'role' => 'housekeeper', 'password' => 'temporary-pass-1'], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(User::count())->toBe(2)->and(ActivityLog::count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'email taken' => [['email' => 'reception@harborlight.test'], 'email'],
    'unknown role' => [['role' => 'owner'], 'role'],
    'short password' => [['password' => 'short'], 'password'],
]);

test('a manager changes a role and a former housekeeper loses their rooms', function () {
    $liza = User::factory()->create(['role' => Role::Housekeeper, 'name' => 'Liza Reyes']);
    $room = Room::factory()->create(['housekeeper_id' => $liza->id]);

    $this->putJson("/api/v1/staff/{$liza->id}/role", ['role' => 'receptionist'])
        ->assertOk()
        ->assertJsonPath('data.role', 'receptionist');
    $this->putJson("/api/v1/staff/{$liza->id}/role", ['role' => 'receptionist'])->assertOk();

    expect($room->fresh()->housekeeper_id)->toBeNull()
        ->and(ActivityLog::pluck('description')->all())->toBe(["Hotel Manager changed Liza Reyes's role from housekeeper to receptionist."]);
});

test('a manager cannot change their own role or deactivate themselves', function () {
    $this->putJson("/api/v1/staff/{$this->manager->id}/role", ['role' => 'receptionist'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['staff' => 'You cannot change your own role.']);
    $this->postJson("/api/v1/staff/{$this->manager->id}/deactivate")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['staff' => 'You cannot deactivate your own account.']);
    $this->putJson("/api/v1/staff/{$this->clerk->id}/role", ['role' => 'owner'])->assertJsonValidationErrors('role');

    expect($this->manager->fresh()->role)->toBe(Role::Manager)
        ->and($this->manager->fresh()->deactivated_at)->toBeNull()
        ->and(ActivityLog::count())->toBe(0);
});

test('deactivating revokes access and reactivating restores it', function () {
    $room = Room::factory()->create();
    $liza = User::factory()->create(['role' => Role::Housekeeper, 'name' => 'Liza Reyes']);
    $room->update(['housekeeper_id' => $liza->id]);
    $lizaToken = $liza->createToken('Phone')->plainTextToken;

    $this->postJson("/api/v1/staff/{$liza->id}/deactivate")
        ->assertOk()
        ->assertJsonPath('data.active', false);

    expect($liza->tokens()->count())->toBe(0)->and($room->fresh()->housekeeper_id)->toBeNull();

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$lizaToken}"])->assertUnauthorized();

    Sanctum::actingAs($this->manager);
    $this->postJson("/api/v1/staff/{$liza->id}/reactivate")
        ->assertOk()
        ->assertJsonPath('data.active', true);

    expect(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager deactivated Liza Reyes.', 'Hotel Manager reactivated Liza Reyes.']);
});

test('the activity log is newest first and can be filtered', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-25 09:00', 'Asia/Manila'));
    ActivityLog::record($this->clerk, 'Mika Flores created a reservation.');
    Carbon::setTestNow(Carbon::parse('2026-11-26 08:30', 'Asia/Manila'));
    ActivityLog::record($this->manager, 'Hotel Manager changed a rate.');
    Carbon::setTestNow(Carbon::parse('2026-11-26 23:30', 'Asia/Manila'));
    ActivityLog::record(null, 'Suitescape PH reservation received for Daniel Cruz.');
    Carbon::setTestNow();

    $this->getJson('/api/v1/activity')
        ->assertOk()
        ->assertJsonPath('data.0.description', 'Suitescape PH reservation received for Daniel Cruz.')
        ->assertJsonPath('data.0.actor', null)
        ->assertJsonPath('data.1.actor', 'Hotel Manager')
        ->assertJsonPath('data.2.time', Carbon::parse('2026-11-25 09:00', 'Asia/Manila')->toIso8601String())
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('filters', ['date' => null, 'user' => null]);

    $this->getJson('/api/v1/activity?date=2026-11-26')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('filters.date', '2026-11-26');

    $this->getJson("/api/v1/activity?user={$this->clerk->id}")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.actor', 'Mika Flores');

    $this->getJson('/api/v1/activity?date=2026-02-31&user[]=1')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('filters', ['date' => null, 'user' => null]);
});

test('the activity log is paginated 50 per page', function () {
    foreach (range(1, 55) as $i) {
        ActivityLog::record($this->manager, "Entry {$i}");
    }

    $this->getJson('/api/v1/activity')->assertJsonCount(50, 'data');
    $this->getJson('/api/v1/activity?page=2')->assertJsonCount(5, 'data');
});

test('staff management through the api is manager only', function (Role $role, string $method, string $path) {
    Sanctum::actingAs(User::factory()->create(['role' => $role]));
    $path = str_replace('{id}', (string) $this->clerk->id, $path);

    $this->json($method, $path, ['name' => 'X', 'email' => 'x@harborlight.test', 'role' => 'manager', 'password' => 'temporary-pass-1'])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($this->clerk->fresh()->role)->toBe(Role::Receptionist)
        ->and($this->clerk->fresh()->deactivated_at)->toBeNull()
        ->and(User::where('email', 'x@harborlight.test')->exists())->toBeFalse();
})->with(function () {
    $cases = [];
    foreach ([Role::Receptionist, Role::Housekeeper] as $role) {
        foreach ([['GET', '/api/v1/staff'], ['POST', '/api/v1/staff'], ['PUT', '/api/v1/staff/{id}/role'], ['POST', '/api/v1/staff/{id}/deactivate'], ['POST', '/api/v1/staff/{id}/reactivate'], ['GET', '/api/v1/activity']] as [$method, $path]) {
            $cases["{$role->value} {$method} {$path}"] = [$role, $method, $path];
        }
    }

    return $cases;
});
