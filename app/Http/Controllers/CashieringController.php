<?php

namespace App\Http\Controllers;

use App\Actions\Cashiering\RecordPayment;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Http\Requests\StorePaymentRequest;
use App\Models\FolioEntry;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CashieringController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('cashiering', [
            'folios' => Reservation::with(['guest', 'room'])->withFolioTotals()
                ->whereNotIn('status', ReservationStatus::releasingRoom())
                ->orderBy('check_in')->orderBy('id')
                ->get()
                ->map(fn (Reservation $reservation) => [
                    'id' => $reservation->id,
                    'guest' => $reservation->guest->name,
                    'room' => $reservation->room->number,
                    'status' => $reservation->status->value,
                    ...$this->totals((int) $reservation->charges, (int) $reservation->payments),
                ]),
        ]);
    }

    public function show(Reservation $reservation): Response
    {
        $reservation->load(['guest', 'room', 'folioEntries'])->loadFolioTotals();

        return Inertia::render('folio', [
            'folio' => [
                'id' => $reservation->id,
                'guest' => $reservation->guest->name,
                'room' => $reservation->room->number,
                'check_in' => $reservation->check_in->toDateString(),
                'check_out' => $reservation->check_out->toDateString(),
                'status' => $reservation->status->value,
                ...$this->totals((int) $reservation->charges, (int) $reservation->payments),
                'entries' => $reservation->folioEntries->sortBy('id')->values()->map(fn (FolioEntry $entry) => [
                    'id' => $entry->id,
                    'type' => $entry->type->value,
                    'description' => $entry->description,
                    'method' => $entry->method?->value,
                    'reference' => $entry->reference,
                    'amount' => $entry->amount,
                    'posted_on' => $entry->created_at->toDateString(),
                ]),
            ],
        ]);
    }

    public function storePayment(StorePaymentRequest $request, RecordPayment $recordPayment, Reservation $reservation): RedirectResponse
    {
        $recordPayment->handle(
            $request->user(),
            $reservation,
            $request->centavos(),
            PaymentMethod::from($request->validated('method')),
            $request->validated('reference'),
        );

        return back();
    }

    /**
     * @return array{charges: int, payments: int, balance: int}
     */
    private function totals(int $charges, int $payments): array
    {
        return ['charges' => $charges, 'payments' => $payments, 'balance' => $charges - $payments];
    }
}
