<?php

namespace App\Actions\Settings;

use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Saves the property settings. The business date is never changed here; only the night audit moves it.
 */
class UpdatePropertySettings
{
    /**
     * @param  array<string, mixed>  $settings  validated settings fields
     */
    public function handle(User $actor, array $settings): Property
    {
        // Locked, so concurrent saves don't interleave field by field, and the save waits for a night audit close.
        $property = DB::transaction(function () use ($settings) {
            $property = Property::query()->lockForUpdate()->firstOrFail();
            $property->update($settings);

            return $property;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} updated property settings.");

        return $property;
    }
}
