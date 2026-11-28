<?php

namespace App\Http\Controllers;

use App\Actions\Maintenance\ClearWorkOrder;
use App\Actions\Maintenance\OpenWorkOrder;
use App\Http\Requests\StoreWorkOrderRequest;
use App\Http\Resources\WorkOrderResource;
use App\Models\Room;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class MaintenanceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('maintenance', [
            // The page doesn't use the room id or the period start.
            'work_orders' => collect(WorkOrderResource::collection(WorkOrder::with('room')->openFirst()->get())->resolve())
                ->map(fn (array $order) => Arr::except($order, ['room_id', 'out_of_service_from'])),
            'rooms' => Room::with('roomType')->orderBy('number')->get()->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'room_type' => $room->roomType->name,
            ]),
        ]);
    }

    public function store(StoreWorkOrderRequest $request, OpenWorkOrder $openWorkOrder): RedirectResponse
    {
        $openWorkOrder->handle($request->user(), $request->validated());

        return back();
    }

    public function clear(Request $request, ClearWorkOrder $clearWorkOrder, WorkOrder $workOrder): RedirectResponse
    {
        $clearWorkOrder->handle($request->user(), $workOrder);

        return back();
    }
}
