<?php

namespace App\Http\Resources;

use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * A folio with its stay dates and every line item, oldest first. Needs `folioEntries` and the folio totals loaded.
 *
 * @mixin Reservation
 */
class FolioDetailResource extends FolioResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'check_in' => $this->check_in->toDateString(),
            'check_out' => $this->check_out->toDateString(),
            'entries' => $this->folioEntries->sortBy('id')->values()->map(fn (FolioEntry $entry) => [
                'id' => $entry->id,
                'type' => $entry->type->value,
                'description' => $entry->description,
                'method' => $entry->method?->value,
                'reference' => $entry->reference,
                'amount' => Money::json($entry->amount),
                'posted_on' => $entry->created_at->toDateString(),
            ]),
        ];
    }
}
