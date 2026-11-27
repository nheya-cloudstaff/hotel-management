<?php

namespace App\Models;

use App\Enums\InventoryStatus;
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
    ];

    protected function casts(): array
    {
        return [
            'readiness' => RoomReadiness::class,
            'inventory_status' => InventoryStatus::class,
        ];
    }

    public function isReadyForArrival(): bool
    {
        return in_array($this->readiness, [RoomReadiness::Clean, RoomReadiness::Inspected], true);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
