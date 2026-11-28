<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Maintenance\ClearWorkOrder;
use App\Actions\Maintenance\OpenWorkOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWorkOrderRequest;
use App\Http\Resources\WorkOrderResource;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MaintenanceController extends Controller
{
    /**
     * Work orders, open ones first, then newest first.
     */
    public function index(): AnonymousResourceCollection
    {
        return WorkOrderResource::collection(WorkOrder::with('room')->openFirst()->paginate(25));
    }

    /**
     * Open a work order. With `out_of_service_through`, the room is out of service from the business date through
     * that date, which may not cover booked nights.
     */
    public function store(StoreWorkOrderRequest $request, OpenWorkOrder $openWorkOrder): JsonResponse
    {
        $order = $openWorkOrder->handle($request->user(), $request->validated());

        return (new WorkOrderResource($order->loadMissing('room')))->response()->setStatusCode(201);
    }

    /**
     * Clear the repair: close the order and put the room back on sale.
     */
    public function clear(Request $request, ClearWorkOrder $clearWorkOrder, WorkOrder $workOrder): WorkOrderResource
    {
        return new WorkOrderResource($clearWorkOrder->handle($request->user(), $workOrder));
    }
}
