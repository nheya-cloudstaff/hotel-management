<?php

namespace App\Http\Resources;

use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WorkOrder
 */
class WorkOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->room_id,
            'room' => $this->room->number,
            'description' => $this->description,
            'out_of_service_from' => $this->out_of_service_from?->toDateString(),
            'out_of_service_through' => $this->out_of_service_through?->toDateString(),
            'status' => $this->isOpen() ? 'open' : 'closed',
            'created_on' => $this->created_at->toDateString(),
        ];
    }
}
