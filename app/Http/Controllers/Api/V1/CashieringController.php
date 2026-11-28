<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cashiering\RecordPayment;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreApiPaymentRequest;
use App\Http\Resources\FolioDetailResource;
use App\Http\Resources\FolioResource;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CashieringController extends Controller
{
    /**
     * Folios of every stay that still holds its room (cancelled and no-show stays are left out), by check-in.
     */
    public function index(): AnonymousResourceCollection
    {
        return FolioResource::collection(
            Reservation::with(['guest', 'room'])->withFolioTotals()
                ->whereNotIn('status', ReservationStatus::releasingRoom())
                ->orderBy('check_in')->orderBy('id')
                ->paginate(25),
        );
    }

    public function show(Reservation $reservation): FolioDetailResource
    {
        return $this->detail($reservation);
    }

    /**
     * Record a payment. `amount` is in centavos and cannot be more than the balance due.
     */
    public function storePayment(StoreApiPaymentRequest $request, RecordPayment $recordPayment, Reservation $reservation): JsonResponse
    {
        $reservation = $recordPayment->handle(
            $request->user(),
            $reservation,
            $request->centavos(),
            PaymentMethod::from($request->validated('method')),
            $request->validated('reference'),
        );

        return $this->detail($reservation)->response()->setStatusCode(201);
    }

    private function detail(Reservation $reservation): FolioDetailResource
    {
        return new FolioDetailResource($reservation->load(['guest', 'room', 'folioEntries'])->loadFolioTotals());
    }
}
