<?php

namespace App\Actions\Staff;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Lets a deactivated staff member sign in again.
 */
class ReactivateStaffMember
{
    public function handle(User $actor, User $user): User
    {
        [$current, $changed] = DB::transaction(function () use ($user) {
            $current = User::lockForStaffChange($user);

            if ($current->isActive()) {
                return [$current, false];
            }

            $current->update(['deactivated_at' => null]);

            return [$current, true];
        }, ReservationGuard::ATTEMPTS);

        if ($changed) {
            ActivityLog::record($actor, "{$actor->name} reactivated {$current->name}.");
        }

        return $current;
    }
}
