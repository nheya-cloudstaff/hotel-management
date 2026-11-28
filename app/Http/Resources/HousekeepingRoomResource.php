<?php

namespace App\Http\Resources;

use App\Enums\RoomReadiness;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A room as housekeeping sees it, including the readiness values the signed-in user may set next.
 *
 * @mixin Room
 */
class HousekeepingRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'room_type' => $this->roomType->name,
            'housekeeper' => $this->housekeeper?->only(['id', 'name']),
            'readiness' => $this->readiness->value,
            'next' => array_map(fn (RoomReadiness $readiness) => $readiness->value, $this->readinessTargetsFor($request->user())),
        ];
    }
}
