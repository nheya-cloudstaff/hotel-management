<?php

use App\Enums\Role;
use App\Models\User;

test('the database seeder creates one user per role', function () {
    $this->seed();

    expect(User::where('role', Role::Manager)->count())->toBe(1)
        ->and(User::where('role', Role::Receptionist)->count())->toBe(1)
        ->and(User::where('role', Role::Housekeeper)->count())->toBe(1);
});
