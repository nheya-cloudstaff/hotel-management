<?php

namespace App\Actions\Staff;

use App\Models\User;
use Illuminate\Validation\ValidationException;

final class StaffGuard
{
    /**
     * Managers change other people's accounts, never their own role or status.
     */
    public static function ensureNotSelf(User $actor, User $user, string $message): void
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['staff' => $message]);
        }
    }
}
