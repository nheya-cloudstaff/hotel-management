<?php

namespace App\Actions\Maintenance;

use App\Http\Requests\StoreWorkOrderRequest;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ReservationGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a work order. With an out-of-service date, the room is out of service from the business date through that
 * date, which must not cover any booked night.
 */
class OpenWorkOrder
{
    public function __construct(private ReservationGuard $guard) {}

    /**
     * @param  array{room_id: int, description: string, out_of_service_through?: string|null}  $data
     */
    public function handle(User $actor, array $data): WorkOrder
    {
        $through = isset($data['out_of_service_through']) ? CarbonImmutable::parse($data['out_of_service_through']) : null;

        $order = DB::transaction(function () use ($actor, $data, $through) {
            // Shared-lock the property row first (same order as the night audit close), so the work order never
            // starts on a business date that a concurrent close is moving past.
            $businessDate = $this->guard->holdBusinessDate()->toImmutable();
            // Bookings lock the room row too, so a new stay cannot slip into the period while we check.
            $room = Room::lockForUpdate()->findOrFail($data['room_id']);

            if ($through?->lt($businessDate)) {
                throw ValidationException::withMessages(['out_of_service_through' => StoreWorkOrderRequest::BEFORE_BUSINESS_DATE]);
            }

            if ($through) {
                $this->ensureNoBookings($room, $businessDate, $through);
            }

            $order = $room->workOrders()->create([
                'description' => $data['description'],
                'out_of_service_from' => $through ? $businessDate : null,
                'out_of_service_through' => $through,
                'opened_by' => $actor->id,
            ]);
            $room->syncInventoryStatus($businessDate);

            return $order;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, sprintf(
            '%s opened a work order for room %s: %s%s.',
            $actor->name,
            $order->room->number,
            $order->description,
            $through ? " (out of service through {$through->format('M j')})" : '',
        ));

        return $order;
    }

    /**
     * Reject the period when active reservations already hold any of its nights, naming each one.
     */
    private function ensureNoBookings(Room $room, CarbonImmutable $from, CarbonImmutable $through): void
    {
        $conflicts = Reservation::with('guest')
            ->where('room_id', $room->id)
            ->holdingNights($from->toDateString(), $through->addDay()->toDateString())
            ->sharedLock()
            ->orderBy('check_in')
            ->get();

        if ($conflicts->isNotEmpty()) {
            throw ValidationException::withMessages([
                'out_of_service_through' => sprintf(
                    'Room %s is booked on those nights: %s.',
                    $room->number,
                    $conflicts->map(fn (Reservation $r) => "{$r->guest->name} ({$r->check_in->format('M j')} – {$r->check_out->format('M j')})")->join(', '),
                ),
            ]);
        }
    }
}
