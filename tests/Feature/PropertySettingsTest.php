<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function validSettings(array $overrides = []): array
{
    return array_merge([
        'name' => 'Harborlight Bay Hotel',
        'location' => 'Clark, Pampanga',
        'timezone' => 'Asia/Manila',
        'currency' => 'PHP',
        'check_in_time' => '15:00',
        'checkout_time' => '11:00',
        'notify_new_bookings' => true,
        'notify_housekeeping_updates' => false,
        'notify_sync_exceptions' => true,
    ], $overrides);
}

test('manager sees the property settings', function () {
    Property::factory()->create(['business_date' => '2026-11-26']);

    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get('/property-settings')
        ->assertInertia(fn (Assert $page) => $page
            ->component('property-settings')
            ->where('settings', [
                'name' => 'Harborlight Hotel',
                'location' => 'Angeles City, Pampanga',
                'timezone' => 'Asia/Manila',
                'currency' => 'PHP',
                'check_in_time' => '14:00',
                'checkout_time' => '12:00',
                'notify_new_bookings' => true,
                'notify_housekeeping_updates' => true,
                'notify_sync_exceptions' => true,
                'business_date' => '2026-11-26',
            ]));
});

test('manager can update the settings and the change is logged', function () {
    $property = Property::factory()->create(['business_date' => '2026-11-26']);
    $manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);

    $this->actingAs($manager)
        ->from('/property-settings')
        ->put('/property-settings', validSettings(['business_date' => '2030-01-01']))
        ->assertRedirect('/property-settings')
        ->assertSessionHasNoErrors();

    $property->refresh();
    expect($property->name)->toBe('Harborlight Bay Hotel')
        ->and($property->location)->toBe('Clark, Pampanga')
        ->and($property->check_in_time)->toBe('15:00')
        ->and($property->checkout_time)->toBe('11:00')
        ->and($property->notify_housekeeping_updates)->toBeFalse()
        ->and($property->business_date->toDateString())->toBe('2026-11-26');

    expect(ActivityLog::where('user_id', $manager->id)->pluck('description')->all())
        ->toBe(['Hotel Manager updated property settings.']);
});

test('invalid settings are rejected', function (array $overrides, string $field) {
    $property = Property::factory()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->from('/property-settings')
        ->put('/property-settings', validSettings($overrides))
        ->assertSessionHasErrors($field);

    expect($property->fresh()->name)->toBe('Harborlight Hotel')
        ->and(ActivityLog::count())->toBe(0);
})->with([
    'blank name' => [['name' => ''], 'name'],
    'unknown time zone' => [['timezone' => 'Mars/Olympus'], 'timezone'],
    'bad check-in time' => [['check_in_time' => '2pm'], 'check_in_time'],
    'bad checkout time' => [['checkout_time' => '25:00'], 'checkout_time'],
    'bad currency' => [['currency' => 'peso'], 'currency'],
]);

test('only managers can update the settings', function (Role $role) {
    $property = Property::factory()->create();

    $this->actingAs(User::factory()->create(['role' => $role]))
        ->put('/property-settings', validSettings())
        ->assertForbidden();

    expect($property->fresh()->name)->toBe('Harborlight Hotel');
})->with([Role::Receptionist, Role::Housekeeper]);

test('shared property name and business date come from stored settings', function () {
    Property::factory()->create([
        'name' => 'Seaside Inn',
        'location' => 'Subic, Zambales',
        'business_date' => '2026-11-26',
    ]);

    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]))
        ->get('/overview')
        ->assertInertia(fn (Assert $page) => $page
            ->where('property', [
                'name' => 'Seaside Inn',
                'location' => 'Subic, Zambales',
                'business_date' => 'Thursday, November 26, 2026',
                'timezone' => 'Asia/Manila',
            ]));
});

test('the seeder creates one property with the default settings', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-26 22:00', 'Asia/Manila'));

    $this->seed();

    expect(Property::count())->toBe(1);
    $property = Property::first();
    expect($property->name)->toBe('Harborlight Hotel')
        ->and($property->location)->toBe('Angeles City, Pampanga')
        ->and($property->timezone)->toBe('Asia/Manila')
        ->and($property->currency)->toBe('PHP')
        ->and($property->check_in_time)->toBe('14:00')
        ->and($property->checkout_time)->toBe('12:00')
        ->and($property->business_date->toDateString())->toBe('2026-11-26');
});
