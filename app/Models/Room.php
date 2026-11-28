<?php

namespace App\Models;

use App\Enums\InventoryStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use Carbon\CarbonInterface;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    protected $fillable = [
        'number',
        'room_type_id',
        'readiness',
        'inventory_status',
        'housekeeper_id',
    ];

    protected function casts(): array
    {
        return [
            'readiness' => RoomReadiness::class,
            'inventory_status' => InventoryStatus::class,
        ];
    }

    /**
     * Limit to a housekeeper's own rooms when the viewer is a housekeeper; everyone else sees every room.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleInHousekeepingTo(Builder $query, User $user): void
    {
        $query->when($user->role === Role::Housekeeper, fn (Builder $query) => $query->where('housekeeper_id', $user->id));
    }

    /**
     * The readiness values the user may move this room to: managers may set any other value,
     * the assigned housekeeper may only take the next cleaning step, everyone else nothing.
     *
     * @return list<RoomReadiness>
     */
    public function readinessTargetsFor(User $user): array
    {
        if ($user->role === Role::Manager) {
            return array_values(array_filter(RoomReadiness::cases(), fn (RoomReadiness $readiness) => $readiness !== $this->readiness));
        }

        if ($user->role === Role::Housekeeper && $this->housekeeper_id === $user->id) {
            return match ($this->readiness) {
                RoomReadiness::Dirty => [RoomReadiness::Cleaning],
                RoomReadiness::Cleaning => [RoomReadiness::Clean],
                default => [],
            };
        }

        return [];
    }

    /**
     * Mark the room Out of service while an open work order covers the business date's night, otherwise Sellable.
     */
    public function syncInventoryStatus(CarbonInterface $businessDate): void
    {
        $blocked = ! self::whereKey($this->id)->sellableOn($businessDate)->exists();

        $this->update(['inventory_status' => $blocked ? InventoryStatus::OutOfService : InventoryStatus::Sellable]);
    }

    /**
     * Rooms with no open work order taking them out of service for the night of $date.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSellableOn(Builder $query, CarbonInterface $date): void
    {
        $query->whereDoesntHave('workOrders', fn (Builder $orders) => $orders->blockingNights(
            $date->toDateString(),
            $date->copy()->addDay()->toDateString(),
        ));
    }

    /**
     * Set-based version of syncInventoryStatus() for every room (used when the business date rolls).
     */
    public static function syncAllInventoryStatuses(CarbonInterface $businessDate): void
    {
        self::sellableOn($businessDate)->update(['inventory_status' => InventoryStatus::Sellable]);
        self::whereNot(fn (Builder $query) => $query->sellableOn($businessDate))->update(['inventory_status' => InventoryStatus::OutOfService]);
    }

    public function isReadyForArrival(): bool
    {
        return in_array($this->readiness, [RoomReadiness::Clean, RoomReadiness::Inspected], true);
    }

    /**
     * @return HasMany<WorkOrder, $this>
     */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id');
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
