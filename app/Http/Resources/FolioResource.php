<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stay's folio totals. Needs the `charges` and `payments` totals loaded (withFolioTotals / loadFolioTotals).
 *
 * @mixin Reservation
 */
class FolioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $charges = (int) $this->charges;
        $payments = (int) $this->payments;

        return [
            'id' => $this->id,
            'guest' => $this->guest->name,
            'room' => $this->room->number,
            'status' => $this->status->value,
            'charges' => Money::json($charges),
            'payments' => Money::json($payments),
            'balance' => Money::json($charges - $payments),
        ];
    }
}
