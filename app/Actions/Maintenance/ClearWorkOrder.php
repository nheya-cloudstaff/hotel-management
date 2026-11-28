<?php

namespace App\Actions\Maintenance;

use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes an open work order and puts its room back on sale unless another open order still covers it.
 */
class ClearWorkOrder
{
    public function __construct(private ReservationGuard $guard) {}

    public function handle(User $actor, WorkOrder $workOrder): WorkOrder
    {
        $order = DB::transaction(function () use ($actor, $workOrder) {
            $businessDate = $this->guard->holdBusinessDate();
            $room = Room::lockForUpdate()->findOrFail($workOrder->room_id);
            $order = WorkOrder::lockForUpdate()->findOrFail($workOrder->id);

            if (! $order->isOpen()) {
                throw ValidationException::withMessages(['work_order' => 'This work order is already closed.']);
            }

            $order->update(['closed_at' => now(), 'closed_by' => $actor->id]);
            $room->syncInventoryStatus($businessDate);

            return $order->setRelation('room', $room);
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} cleared the repair on room {$order->room->number}: {$order->description}.");

        return $order;
    }
}
