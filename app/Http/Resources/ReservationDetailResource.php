<?php

namespace App\Http\Resources;

use App\Enums\ReservationAction;
use App\Models\Property;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * A reservation with its folio balance and what the front desk can do with it on the business date.
 *
 * @mixin Reservation
 */
class ReservationDetailResource extends ReservationResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $businessDate = Property::current()->business_date;
        $balance = $this->balance();

        return [
            ...parent::toArray($request),
            'balance' => ['amount' => $balance, 'formatted' => Money::peso($balance)],
            'actions' => array_map(fn (ReservationAction $action) => $action->value, $this->allowedActions($businessDate)),
            'check_in_blocked' => $this->displayBlocker(ReservationAction::CheckIn, $businessDate),
            'check_out_blocked' => $this->displayBlocker(ReservationAction::CheckOut, $businessDate),
        ];
    }
}
