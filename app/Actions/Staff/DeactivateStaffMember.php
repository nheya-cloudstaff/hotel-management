<?php

namespace App\Actions\Staff;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Deactivates another staff member: they can't sign in, their rooms are unassigned and their API tokens revoked.
 */
class DeactivateStaffMember
{
    public function handle(User $actor, User $user): User
    {
        StaffGuard::ensureNotSelf($actor, $user, 'You cannot deactivate your own account.');

        [$current, $changed] = DB::transaction(function () use ($user) {
            $current = User::lockForStaffChange($user);

            if (! $current->isActive()) {
                return [$current, false];
            }

            User::ensureManagerRemains($current, null);
            $current->update(['deactivated_at' => now()]);
            $current->releaseAssignedRooms();
            $current->tokens()->delete();

            return [$current, true];
        }, ReservationGuard::ATTEMPTS);

        if ($changed) {
            ActivityLog::record($actor, "{$actor->name} deactivated {$current->name}.");
        }

        return $current;
    }
}
