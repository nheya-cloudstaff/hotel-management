<?php

namespace App\Actions\Staff;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Changes another staff member's role, keeping at least one active manager. A former housekeeper's rooms are unassigned.
 */
class ChangeStaffRole
{
    public function handle(User $actor, User $user, Role $role): User
    {
        StaffGuard::ensureNotSelf($actor, $user, 'You cannot change your own role.');

        [$current, $previous] = DB::transaction(function () use ($user, $role) {
            $current = User::lockForStaffChange($user);
            User::ensureManagerRemains($current, $role);

            $previous = $current->role;
            $current->update(['role' => $role]);

            if ($role !== Role::Housekeeper) {
                $current->releaseAssignedRooms();
            }

            return [$current, $previous];
        }, ReservationGuard::ATTEMPTS);

        if ($previous !== $role) {
            ActivityLog::record($actor, "{$actor->name} changed {$current->name}'s role from {$previous->value} to {$role->value}.");
        }

        return $current;
    }
}
