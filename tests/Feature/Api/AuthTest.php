<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    Property::factory()->create(['name' => 'Harborlight Hotel', 'location' => 'Angeles City, Pampanga', 'business_date' => '2026-11-27', 'timezone' => 'Asia/Manila']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores', 'email' => 'reception@harborlight.test']);
});

function bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
}

test('a staff member signs in for a token that identifies them', function () {
    $response = $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password', 'device_name' => 'Front desk iPad'])
        ->assertCreated()
        ->assertJsonPath('data.user', [
            'id' => $this->clerk->id,
            'name' => 'Mika Flores',
            'email' => 'reception@harborlight.test',
            'role' => 'receptionist',
            'modules' => ['overview', 'reservations', 'housekeeping', 'guests', 'cashiering'],
        ]);

    $this->getJson('/api/v1/me', bearer($response->json('data.token')))
        ->assertOk()
        ->assertJsonPath('data.user.email', 'reception@harborlight.test')
        ->assertJsonPath('data.property', [
            'name' => 'Harborlight Hotel',
            'location' => 'Angeles City, Pampanga',
            'business_date' => '2026-11-27',
            'timezone' => 'Asia/Manila',
        ]);

    expect(PersonalAccessToken::sole()->name)->toBe('Front desk iPad');
});

test('bad sign-ins are rejected', function () {
    $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'wrong', 'device_name' => 'iPad'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->clerk->update(['deactivated_at' => now()]);
    $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password', 'device_name' => 'iPad'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'This account has been deactivated.']);

    $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password'])
        ->assertJsonValidationErrors('device_name');

    expect(PersonalAccessToken::count())->toBe(0);
});

test('repeated failed sign-ins are throttled', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'wrong', 'device_name' => 'iPad']);
    }

    $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password', 'device_name' => 'iPad'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(PersonalAccessToken::count())->toBe(0);
});

test('requests without a valid token get a json 401', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    $this->get('/api/v1/me')->assertUnauthorized()->assertHeader('content-type', 'application/json');
    $this->getJson('/api/v1/me', bearer('1|not-a-real-token'))->assertUnauthorized();
});

test('staff can list and revoke their own tokens', function () {
    $ipad = $this->clerk->createToken('Front desk iPad')->plainTextToken;
    $phone = $this->clerk->createToken('Phone');
    $other = User::factory()->create()->createToken('Not mine');

    $this->getJson('/api/v1/auth/tokens', bearer($ipad))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Front desk iPad')
        ->assertJsonStructure(['data' => [['id', 'name', 'last_used_at', 'created_at']]]);

    $this->deleteJson("/api/v1/auth/tokens/{$other->accessToken->id}", [], bearer($ipad))->assertNotFound();
    $this->deleteJson("/api/v1/auth/tokens/{$phone->accessToken->id}", [], bearer($ipad))->assertNoContent();
    $this->deleteJson('/api/v1/auth/tokens/current', [], bearer($ipad))->assertNoContent();

    expect(PersonalAccessToken::pluck('name')->all())->toBe(['Not mine']);
});

test('a deactivated staff member loses api access and their tokens', function () {
    $token = $this->clerk->createToken('iPad')->plainTextToken;
    $this->clerk->update(['deactivated_at' => now()]);

    $this->getJson('/api/v1/me', bearer($token))->assertUnauthorized()->assertJson(['message' => 'This account has been deactivated.']);

    $this->clerk->update(['deactivated_at' => null]);
    $manager = User::factory()->create(['role' => Role::Manager]);
    $this->actingAs($manager)->post("/staff/{$this->clerk->id}/deactivate")->assertSessionHasNoErrors();

    expect($this->clerk->tokens()->count())->toBe(0);
});

test('api routes enforce module access with a json 403', function () {
    Route::middleware(['api', 'auth:sanctum', 'module:night-audit'])->get('api/v1/test-night-audit', fn () => ['ok' => true]);
    $token = $this->clerk->createToken('iPad')->plainTextToken;

    $this->get('/api/v1/test-night-audit', bearer($token))->assertForbidden()->assertHeader('content-type', 'application/json');
});

test('api errors are json, never html', function () {
    $token = $this->clerk->createToken('iPad')->plainTextToken;

    $this->get('/api/v1/does-not-exist', ['Authorization' => "Bearer {$token}"])->assertNotFound()->assertHeader('content-type', 'application/json');
    $this->post('/api/v1/me', [], ['Authorization' => "Bearer {$token}"])->assertStatus(405)->assertHeader('content-type', 'application/json');
});

test('api requests are rate limited per user', function () {
    $token = $this->clerk->createToken('iPad')->plainTextToken;

    foreach (range(1, 120) as $request) {
        $this->getJson('/api/v1/me', bearer($token))->assertOk();
    }

    $this->getJson('/api/v1/me', bearer($token))->assertTooManyRequests()->assertJsonStructure(['message']);

    // A second token doesn't buy more requests.
    $this->getJson('/api/v1/me', bearer($this->clerk->createToken('Phone')->plainTextToken))->assertTooManyRequests();
});

test('api sign-ins and token revocations are recorded in the activity log', function () {
    $token = $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password', 'device_name' => 'Front desk iPad'])
        ->json('data.token');
    $phone = $this->clerk->createToken('Phone');

    $this->deleteJson("/api/v1/auth/tokens/{$phone->accessToken->id}", [], bearer($token))->assertNoContent();
    $this->deleteJson('/api/v1/auth/tokens/current', [], bearer($token))->assertNoContent();

    expect(ActivityLog::pluck('description')->all())->toBe([
        'Mika Flores signed in to the API on Front desk iPad.',
        'Mika Flores revoked the API token for Phone.',
        'Mika Flores signed out of the API on Front desk iPad.',
    ]);
});

test('token sign-in is limited per ip across emails', function () {
    foreach (range(1, 20) as $attempt) {
        $this->postJson('/api/v1/auth/tokens', ['email' => "nobody{$attempt}@harborlight.test", 'password' => 'wrong', 'device_name' => 'iPad'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password', 'device_name' => 'iPad'])
        ->assertTooManyRequests();
});

test('the api docs declare bearer token auth', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->get('/docs/api.json')
        ->assertOk()
        ->assertJsonPath('components.securitySchemes.http.scheme', 'bearer');
});

test('the api docs are for managers only', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->get('/docs/api')->assertOk();
    $this->actingAs($this->clerk)->get('/docs/api')->assertForbidden();
});

test('the api docs are off in production unless enabled', function () {
    $manager = User::factory()->create(['role' => Role::Manager]);
    app()['env'] = 'production';

    $this->actingAs($manager)->get('/docs/api')->assertForbidden();

    config(['scramble.enabled_in_production' => true]);
    $this->actingAs($manager)->get('/docs/api')->assertOk();
});

test('signing in upgrades an outdated password hash on the web and the api', function (string $via) {
    User::whereKey($this->clerk->id)->toBase()->update(['password' => password_hash('password', PASSWORD_BCRYPT, ['cost' => 5])]);
    expect(Hash::needsRehash($this->clerk->fresh()->password))->toBeTrue();

    $via === 'web'
        ? $this->post('/login', ['email' => 'reception@harborlight.test', 'password' => 'password'])->assertSessionHasNoErrors()
        : $this->postJson('/api/v1/auth/tokens', ['email' => 'reception@harborlight.test', 'password' => 'password', 'device_name' => 'iPad'])->assertCreated();

    expect(Hash::needsRehash($this->clerk->fresh()->password))->toBeFalse();
})->with(['web', 'api']);
