<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkOrderRequest;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\WorkOrder;
use App\Services\ReservationGuard;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MaintenanceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('maintenance', [
            'work_orders' => WorkOrder::with('room')
                ->orderByRaw('closed_at is not null')
                ->latest('id')
                ->get()
                ->map(fn (WorkOrder $order) => [
                    'id' => $order->id,
                    'room' => $order->room->number,
                    'description' => $order->description,
                    'out_of_service_through' => $order->out_of_service_through?->toDateString(),
                    'status' => $order->isOpen() ? 'open' : 'closed',
                    'created_on' => $order->created_at->toDateString(),
                ]),
            'rooms' => Room::with('roomType')->orderBy('number')->get()->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'room_type' => $room->roomType->name,
            ]),
        ]);
    }

    public function store(StoreWorkOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $through = isset($data['out_of_service_through']) ? CarbonImmutable::parse($data['out_of_service_through']) : null;

        $order = DB::transaction(function () use ($request, $data, $through) {
            // Shared-lock the property row first (same order as the night audit close), so the work order never
            // starts on a business date that a concurrent close is moving past.
            $businessDate = app(ReservationGuard::class)->holdBusinessDate()->toImmutable();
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
                'opened_by' => $request->user()->id,
            ]);
            $room->syncInventoryStatus($businessDate);

            return $order;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), sprintf(
            '%s opened a work order for room %s: %s%s.',
            $request->user()->name,
            $order->room->number,
            $order->description,
            $through ? " (out of service through {$through->format('M j')})" : '',
        ));

        return back();
    }

    public function clear(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        DB::transaction(function () use ($request, $workOrder) {
            $businessDate = app(ReservationGuard::class)->holdBusinessDate();
            $room = Room::lockForUpdate()->findOrFail($workOrder->room_id);
            $order = WorkOrder::lockForUpdate()->findOrFail($workOrder->id);

            if (! $order->isOpen()) {
                throw ValidationException::withMessages(['work_order' => 'This work order is already closed.']);
            }

            $order->update(['closed_at' => now(), 'closed_by' => $request->user()->id]);
            $room->syncInventoryStatus($businessDate);
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), "{$request->user()->name} cleared the repair on room {$workOrder->room->number}: {$workOrder->description}.");

        return back();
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
