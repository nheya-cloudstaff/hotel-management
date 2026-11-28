<?php

namespace App\Http\Resources;

use App\Models\Guest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A guest in the directory with their latest stay. Needs `lastStay.room` loaded.
 *
 * @mixin Guest
 */
class GuestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stay = $this->lastStay;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'last_stay' => $stay ? [
                'id' => $stay->id,
                'room' => $stay->room->number,
                'check_in' => $stay->check_in->toDateString(),
                'check_out' => $stay->check_out->toDateString(),
                'source' => $stay->source->value,
            ] : null,
        ];
    }
}
