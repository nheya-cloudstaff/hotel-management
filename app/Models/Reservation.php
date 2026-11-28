<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\FolioEntryType;
use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Observers\ReservationObserver;
use App\Support\Money;
use Carbon\CarbonInterface;
use Closure;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(ReservationObserver::class)]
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
        'external_reference',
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
     * Why the room cannot hold the nights (an open work order takes it out of service, or it is already booked), or null when it can.
     * Uses locking reads so that, inside a transaction holding the room lock, it sees the latest committed rows.
     */
    public static function roomConflict(Room $room, string $checkIn, string $checkOut, ?int $ignoreId = null): ?string
    {
        if ($room->workOrders()->blockingNights($checkIn, $checkOut)->sharedLock()->exists()) {
            return "Room {$room->number} is out of service for some of those nights.";
        }

        $taken = self::overlapping($room->id, $checkIn, $checkOut)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->sharedLock()
            ->exists();

        return $taken ? "Room {$room->number} is already booked for some of those nights." : null;
    }

    /**
     * Confirmed stays still waiting to check in on the date.
     *
     * @param  Builder<self>  $query
     */
    public function scopeArrivingOn(Builder $query, CarbonInterface $date): void
    {
        $query->where('status', ReservationStatus::Confirmed)->whereDate('check_in', $date);
    }

    /**
     * Checked-in stays still waiting to check out on the date.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDepartingOn(Builder $query, CarbonInterface $date): void
    {
        $query->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', $date);
    }

    /**
     * The front desk actions the stay allows on the given business date.
     *
     * @return list<ReservationAction>
     */
    public function allowedActions(CarbonInterface $businessDate): array
    {
        return array_values(array_filter(
            ReservationAction::frontDesk(),
            fn (ReservationAction $action) => $this->blocker($action, $businessDate) === null,
        ));
    }

    public function allows(ReservationAction $action, CarbonInterface $businessDate): bool
    {
        return $this->blocker($action, $businessDate) === null;
    }

    /**
     * Why the action is not allowed on the business date, or null when it is.
     */
    public function blocker(ReservationAction $action, CarbonInterface $businessDate): ?string
    {
        if ($this->status !== $action->requiredStatus()) {
            return $action->rejection();
        }

        return match ($action) {
            ReservationAction::CheckIn => $this->arrivalBlocker($businessDate),
            ReservationAction::NoShow => $this->check_in->isSameDay($businessDate) ? null : 'Only arrivals due today can be marked no-show.',
            ReservationAction::CheckOut => ($due = $this->balance()) > 0 ? 'A balance of '.Money::peso($due).' is still due.' : null,
            default => null,
        };
    }

    /**
     * Why a status-appropriate action is blocked (e.g. a dirty room or an unpaid balance), for display.
     * Null when the action isn't for this status at all, or when it is allowed.
     */
    public function displayBlocker(ReservationAction $action, CarbonInterface $businessDate): ?string
    {
        return $this->status === $action->requiredStatus() ? $this->blocker($action, $businessDate) : null;
    }

    private function arrivalBlocker(CarbonInterface $businessDate): ?string
    {
        if (! $this->check_in->isSameDay($businessDate)) {
            return "Arrives {$this->check_in->format('M j')}, not on the business date.";
        }

        if (! $this->room->isReadyForArrival()) {
            return "Room {$this->room->number} is {$this->room->readiness->value}. It must be clean or inspected first.";
        }

        return null;
    }

    public function nights(): int
    {
        return (int) $this->check_in->diffInDays($this->check_out);
    }

    /**
     * Post (or recalculate) the room charge: nights × the room type's base rate.
     */
    public function postRoomCharge(): void
    {
        // Reload: the room may have just changed, leaving a stale cached relation.
        $this->load('room.roomType');
        $rate = $this->room->roomType->base_rate;
        $nights = $this->nights();

        $this->folioEntries()->updateOrCreate(['type' => FolioEntryType::RoomCharge], [
            'description' => sprintf('Room %s · %d %s × %s', $this->room->number, $nights, $nights === 1 ? 'night' : 'nights', Money::peso($rate)),
            'amount' => $nights * $rate,
        ]);
    }

    public function removeRoomCharge(): void
    {
        $this->folioEntries()->where('type', FolioEntryType::RoomCharge)->delete();
    }

    /**
     * Charges minus payments, in centavos.
     */
    public function balance(): int
    {
        $totals = $this->folioEntries()->toBase()
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return (int) $totals->get(FolioEntryType::RoomCharge->value, 0) - (int) $totals->get(FolioEntryType::Payment->value, 0);
    }

    /**
     * Adds `charges` and `payments` sums (centavos, possibly null) to the query.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithFolioTotals(Builder $query): void
    {
        $query->withSum(self::folioSums(), 'amount');
    }

    public function loadFolioTotals(): self
    {
        return $this->loadSum(self::folioSums(), 'amount');
    }

    /**
     * @return array<string, Closure(Builder<FolioEntry>): void>
     */
    private static function folioSums(): array
    {
        return [
            'folioEntries as charges' => fn (Builder $query) => $query->where('type', FolioEntryType::RoomCharge),
            'folioEntries as payments' => fn (Builder $query) => $query->where('type', FolioEntryType::Payment),
        ];
    }

    /**
     * @return HasMany<FolioEntry, $this>
     */
    public function folioEntries(): HasMany
    {
        return $this->hasMany(FolioEntry::class);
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
