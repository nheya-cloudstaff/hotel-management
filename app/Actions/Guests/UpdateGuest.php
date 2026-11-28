<?php

namespace App\Actions\Guests;

use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a guest's name and contact details. Names stay unique because new bookings reuse a guest by name.
 */
class UpdateGuest
{
    /**
     * @param  array{name: string, email?: string|null, phone?: string|null}  $data
     */
    public function handle(User $actor, Guest $guest, array $data): Guest
    {
        try {
            [$locked, $previousName] = DB::transaction(function () use ($guest, $data) {
                // Update the current row, not the route-bound copy: Eloquent skips writes it thinks are no-ops.
                $locked = Guest::lockForUpdate()->findOrFail($guest->id);
                $previousName = $locked->name;
                $locked->update($data);

                return [$locked, $previousName];
            }, ReservationGuard::ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            // Another request took the name between validation and the update.
            throw ValidationException::withMessages(['name' => 'Another guest already has this name.']);
        }

        if ($locked->wasChanged()) {
            ActivityLog::record($actor, $previousName === $locked->name
                ? "{$actor->name} updated the contact details for {$locked->name}."
                : "{$actor->name} updated the contact details for {$locked->name} (formerly {$previousName}).");
        }

        return $locked;
    }
}
