<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\InventoryStatus;
use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Enums\RoomReadiness;
use Carbon\CarbonInterface;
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
     * Why the room cannot hold the nights (out of service or already booked), or null when it can.
     */
    public static function roomConflict(Room $room, string $checkIn, string $checkOut, ?int $ignoreId = null): ?string
    {
        if ($room->inventory_status === InventoryStatus::OutOfService) {
            return "Room {$room->number} is out of service.";
        }

        $taken = self::overlapping($room->id, $checkIn, $checkOut)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            // A locking read sees the latest committed rows inside a transaction (not the snapshot).
            ->sharedLock()
            ->exists();

        return $taken ? "Room {$room->number} is already booked for some of those nights." : null;
    }

    /**
     * The lifecycle actions the stay allows on the given business date.
     *
     * @return list<ReservationAction>
     */
    public function allowedActions(CarbonInterface $businessDate): array
    {
        return match ($this->status) {
            ReservationStatus::Confirmed => [
                ...($this->checkInBlocker($businessDate) === null ? [ReservationAction::CheckIn] : []),
                ReservationAction::Edit,
                ReservationAction::Cancel,
            ],
            ReservationStatus::CheckedIn => [ReservationAction::CheckOut],
            default => [],
        };
    }

    public function allows(ReservationAction $action, CarbonInterface $businessDate): bool
    {
        return in_array($action, $this->allowedActions($businessDate), true);
    }

    /**
     * Why a confirmed stay cannot check in on the business date, or null when it can.
     */
    public function checkInBlocker(CarbonInterface $businessDate): ?string
    {
        if ($this->status !== ReservationStatus::Confirmed) {
            return 'Only confirmed reservations can be checked in.';
        }

        if (! $this->check_in->isSameDay($businessDate)) {
            return "Arrives {$this->check_in->format('M j')}, not on the business date.";
        }

        if (! in_array($this->room->readiness, [RoomReadiness::Clean, RoomReadiness::Inspected], true)) {
            return "Room {$this->room->number} is {$this->room->readiness->value}. It must be clean or inspected first.";
        }

        return null;
    }

    public function nights(): int
    {
        return (int) $this->check_in->diffInDays($this->check_out);
    }

    /**
     * Estimated room charges in centavos (nights × base rate) until folios arrive in US-007.
     */
    public function estimatedBalance(): int
    {
        return $this->nights() * $this->room->roomType->base_rate;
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
