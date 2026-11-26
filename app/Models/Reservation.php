<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    protected $fillable = [
        'guest_id',
        'room_id',
        'check_in',
        'check_out',
        'source',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'source' => BookingSource::class,
            'status' => ReservationStatus::class,
        ];
    }

    /**
     * Reservations in the room that hold any night from $checkIn up to (not including) $checkOut.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, int $roomId, string $checkIn, string $checkOut): void
    {
        $query->where('room_id', $roomId)->holdingNights($checkIn, $checkOut);
    }

    /**
     * Active reservations (any room) that hold any night from $checkIn up to (not including) $checkOut.
     *
     * @param  Builder<self>  $query
     */
    public function scopeHoldingNights(Builder $query, string $checkIn, string $checkOut): void
    {
        $query->whereNotIn('status', ReservationStatus::releasingRoom())
            ->where('check_in', '<', $checkOut)
            ->where('check_out', '>', $checkIn);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
