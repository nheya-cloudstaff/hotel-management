<?php

namespace App\Http\Resources;

use App\Models\SyncEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SyncEvent
 */
class SyncEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'direction' => $this->direction,
            'event' => $this->event->value,
            'room_type' => $this->roomType?->name,
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'last_error' => $this->last_error,
            'retryable' => $this->isRetryable(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
