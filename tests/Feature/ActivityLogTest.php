<?php

use App\Models\ActivityLog;
use App\Models\User;

test('a successful login records one activity entry for the user', function () {
    $this->freezeSecond();
    $user = User::factory()->create(['name' => 'Mika Flores']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    expect(ActivityLog::count())->toBe(1);
    $entry = ActivityLog::first();
    expect($entry->user_id)->toBe($user->id)
        ->and($entry->description)->toBe('Mika Flores signed in.')
        ->and($entry->created_at->equalTo(now()))->toBeTrue();
});

test('a failed login records no activity', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

    expect(ActivityLog::count())->toBe(0);
});
