<?php

namespace App\Observers;

use App\Models\WorkOrder;
use App\Services\Suitescape\ChannelSync;

/**
 * Pushes availability when an out-of-service period starts or ends.
 */
class WorkOrderObserver
{
    public function __construct(private ChannelSync $sync) {}

    public function saved(WorkOrder $order): void
    {
        $takesRoomOut = $order->out_of_service_from !== null;

        if ($takesRoomOut && ($order->wasRecentlyCreated || $order->wasChanged(['closed_at', 'out_of_service_from', 'out_of_service_through']))) {
            $this->sync->availabilityChanged([$order->room()->value('room_type_id')]);
        }
    }
}
