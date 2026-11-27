<?php

namespace App\Models;

use App\Enums\InventoryStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function isReadyForArrival(): bool
    {
        return in_array($this->readiness, [RoomReadiness::Clean, RoomReadiness::Inspected], true);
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
