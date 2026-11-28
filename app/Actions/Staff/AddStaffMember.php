<?php

namespace App\Actions\Staff;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Adds a staff account with an initial password the manager shares with them.
 */
class AddStaffMember
{
    /**
     * @param  array{name: string, email: string, role: string, password: string}  $data
     */
    public function handle(User $actor, array $data): User
    {
        try {
            $user = User::create($data);
        } catch (UniqueConstraintViolationException) {
            // Another request added the same email between validation and the insert.
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }

        ActivityLog::record($actor, "{$actor->name} added {$user->name} as {$user->role->value}.");

        return $user;
    }
}
