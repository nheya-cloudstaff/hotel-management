<?php

namespace App\Actions\Cashiering;

use App\Enums\FolioEntryType;
use App\Enums\PaymentMethod;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationGuard;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Posts a payment to a stay's folio, never more than the balance due (re-checked under the folio lock).
 */
class RecordPayment
{
    public function __construct(private ReservationGuard $guard) {}

    public function handle(User $actor, Reservation $reservation, int $amount, PaymentMethod $method, ?string $reference): Reservation
    {
        $reservation = DB::transaction(function () use ($actor, $reservation, $amount, $method, $reference) {
            $locked = $this->guard->lockForPayment($reservation, $amount);

            $locked->folioEntries()->create([
                'type' => FolioEntryType::Payment,
                'description' => "{$method->label()} payment",
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'user_id' => $actor->id,
            ]);

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, sprintf(
            '%s recorded a %s %s payment for %s (room %s).',
            $actor->name,
            Money::peso($amount),
            $method->label(),
            $reservation->guest->name,
            $reservation->room->number,
        ));

        return $reservation;
    }
}
