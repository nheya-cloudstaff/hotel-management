<?php

namespace App\Http\Controllers;

use App\Enums\FolioEntryType;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Http\Requests\StorePaymentRequest;
use App\Models\ActivityLog;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Services\ReservationGuard;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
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

    public function storePayment(StorePaymentRequest $request, ReservationGuard $guard, Reservation $reservation): RedirectResponse
    {
        $amount = $request->centavos();
        $method = PaymentMethod::from($request->validated('method'));

        $reservation = DB::transaction(function () use ($guard, $reservation, $request, $amount, $method) {
            $locked = $guard->lockForPayment($reservation, $amount);

            $locked->folioEntries()->create([
                'type' => FolioEntryType::Payment,
                'description' => "{$method->label()} payment",
                'amount' => $amount,
                'method' => $method,
                'reference' => $request->validated('reference'),
                'user_id' => $request->user()->id,
            ]);

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), sprintf(
            '%s recorded a %s %s payment for %s (room %s).',
            $request->user()->name,
            Money::peso($amount),
            $method->label(),
            $reservation->guest->name,
            $reservation->room->number,
        ));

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
