<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

$modulePaths = [
    'overview' => '/overview',
    'reservations' => '/reservations',
    'rooms-rates' => '/rooms-rates',
    'housekeeping' => '/housekeeping',
    'maintenance' => '/maintenance',
    'guests' => '/guests',
    'cashiering' => '/cashiering',
    'night-audit' => '/night-audit',
    'reports' => '/reports',
    'channel-manager' => '/channel-manager',
    'staff' => '/staff',
    'property-settings' => '/property-settings',
];

$allowed = [
    'manager' => array_keys($modulePaths),
    'receptionist' => ['overview', 'reservations', 'guests', 'cashiering', 'housekeeping'],
    'housekeeper' => ['housekeeping'],
];

test('guests are redirected to login', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/', '/overview']);

test('signing in sends the user to the home page', function () {
    $user = User::factory()->create(['role' => Role::Manager]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('home', absolute: false));
});

test('home redirects each role to its first allowed module', function (Role $role, string $expected) {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get('/')
        ->assertRedirect($expected);
})->with([
    'manager' => [Role::Manager, '/overview'],
    'receptionist' => [Role::Receptionist, '/overview'],
    'housekeeper' => [Role::Housekeeper, '/housekeeping'],
]);

test('module routes allow or forbid each role', function (string $role, string $module, string $path) use ($allowed) {
    $response = $this->actingAs(User::factory()->create(['role' => Role::from($role)]))->get($path);

    $response->assertStatus(in_array($module, $allowed[$role], true) ? 200 : 403);
})->with(function () use ($modulePaths) {
    foreach (['manager', 'receptionist', 'housekeeper'] as $role) {
        foreach ($modulePaths as $module => $path) {
            yield "{$role} {$module}" => [$role, $module, $path];
        }
    }
});

test('module page renders its title', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get('/channel-manager')
        ->assertInertia(fn (Assert $page) => $page
            ->component('module-placeholder')
            ->where('title', 'Channel manager'));
});

test('manager navigation lists every module in its group', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get('/overview')
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation', [
                ['title' => 'Operations', 'items' => [
                    ['key' => 'overview', 'title' => 'Overview', 'url' => '/overview'],
                    ['key' => 'reservations', 'title' => 'Reservations', 'url' => '/reservations'],
                    ['key' => 'rooms-rates', 'title' => 'Rooms & rates', 'url' => '/rooms-rates'],
                    ['key' => 'housekeeping', 'title' => 'Housekeeping', 'url' => '/housekeeping'],
                    ['key' => 'maintenance', 'title' => 'Maintenance', 'url' => '/maintenance'],
                    ['key' => 'guests', 'title' => 'Guests', 'url' => '/guests'],
                ]],
                ['title' => 'Finance', 'items' => [
                    ['key' => 'cashiering', 'title' => 'Cashiering', 'url' => '/cashiering'],
                    ['key' => 'night-audit', 'title' => 'Night audit', 'url' => '/night-audit'],
                    ['key' => 'reports', 'title' => 'Reports', 'url' => '/reports'],
                ]],
                ['title' => 'Property', 'items' => [
                    ['key' => 'channel-manager', 'title' => 'Channel manager', 'url' => '/channel-manager'],
                    ['key' => 'staff', 'title' => 'Staff & activity', 'url' => '/staff'],
                    ['key' => 'property-settings', 'title' => 'Settings', 'url' => '/property-settings'],
                ]],
            ]));
});

test('receptionist navigation hides modules they cannot open', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]))
        ->get('/overview')
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation', [
                ['title' => 'Operations', 'items' => [
                    ['key' => 'overview', 'title' => 'Overview', 'url' => '/overview'],
                    ['key' => 'reservations', 'title' => 'Reservations', 'url' => '/reservations'],
                    ['key' => 'housekeeping', 'title' => 'Housekeeping', 'url' => '/housekeeping'],
                    ['key' => 'guests', 'title' => 'Guests', 'url' => '/guests'],
                ]],
                ['title' => 'Finance', 'items' => [
                    ['key' => 'cashiering', 'title' => 'Cashiering', 'url' => '/cashiering'],
                ]],
            ]));
});

test('housekeeper navigation only shows housekeeping', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Housekeeper]))
        ->get('/housekeeping')
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation', [
                ['title' => 'Operations', 'items' => [
                    ['key' => 'housekeeping', 'title' => 'Housekeeping', 'url' => '/housekeeping'],
                ]],
            ]));
});
