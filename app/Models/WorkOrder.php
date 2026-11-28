<?php

namespace App\Models;

use App\Observers\WorkOrderObserver;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(WorkOrderObserver::class)]
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasFactory;

    protected $fillable = [
        'room_id',
        'description',
        'out_of_service_from',
        'out_of_service_through',
        'opened_by',
        'closed_at',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'out_of_service_from' => 'date',
            'out_of_service_through' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * Open orders that take the room out of service for any night from $checkIn up to (not including) $checkOut.
     * The out-of-service period covers the nights from `out_of_service_from` through `out_of_service_through`, inclusive.
     *
     * @param  Builder<self>  $query
     */
    public function scopeBlockingNights(Builder $query, string $checkIn, string $checkOut): void
    {
        $query->whereNull('closed_at')
            ->whereNotNull('out_of_service_from')
            ->where('out_of_service_from', '<', $checkOut)
            ->where('out_of_service_through', '>=', $checkIn);
    }

    /**
     * Open orders first, then newest first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpenFirst(Builder $query): void
    {
        $query->orderByRaw('closed_at is not null')->latest('id');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
