<?php

namespace App\Observers;

use App\Models\RoomType;
use App\Services\Suitescape\ChannelSync;

/**
 * Pushes the rate when it changes, and everything when a room type is first mapped to a listing.
 */
class RoomTypeObserver
{
    public function __construct(private ChannelSync $sync) {}

    public function updated(RoomType $roomType): void
    {
        if ($roomType->wasChanged('listing_id')) {
            $this->sync->fullPush($roomType);

            return;
        }

        if ($roomType->wasChanged('base_rate')) {
            $this->sync->rateChanged($roomType);
        }
    }
}
