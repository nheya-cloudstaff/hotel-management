<?php

namespace App\Http\Resources;

use App\Models\Room;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 */
class RoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'room_type_id' => $this->room_type_id,
            'room_type' => $this->roomType->name,
            'base_rate' => Money::json($this->roomType->base_rate),
            'readiness' => $this->readiness->value,
            'inventory_status' => $this->inventory_status->value,
        ];
    }
}
