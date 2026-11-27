<?php

namespace App\Models;

use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row in the Suitescape PH sync activity.
 */
class SyncEvent extends Model
{
    /**
     * Pushes are retried after these delays (seconds); after the last one the event stays Retry required.
     */
    public const BACKOFF = [60, 300, 900];

    /**
     * A Pending event untouched for this long has lost its job (e.g. the process died before queueing it).
     */
    public const STALE_AFTER_MINUTES = 15;

    public const OUTBOUND = 'outbound';

    public const INBOUND = 'inbound';

    protected $fillable = [
        'direction',
        'external_event_id',
        'external_reference',
        'payload',
        'event',
        'room_type_id',
        'status',
        'attempts',
        'job_token',
        'last_error',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'event' => SyncEventType::class,
            'payload' => 'array',
            'status' => SyncStatus::class,
            'attempts' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Reference shown in sync activity: Suitescape PH's reservation reference for inbound events, otherwise
     * our own SYNC-000042 (sent in outbound payloads; the Idempotency-Key adds the attempt).
     *
     * @return Attribute<string, never>
     */
    protected function reference(): Attribute
    {
        return Attribute::get(fn () => $this->direction === self::INBOUND && $this->external_reference
            ? $this->external_reference
            : sprintf('SYNC-%06d', $this->id));
    }

    public function isInbound(): bool
    {
        return $this->direction === self::INBOUND;
    }

    /**
     * Failed events, and Pending events whose job appears to have been lost.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRetryable(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('status', SyncStatus::RetryRequired)
            ->orWhere(fn (Builder $q) => $q->where('status', SyncStatus::Pending)->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))));
    }

    public function isRetryable(): bool
    {
        return $this->status === SyncStatus::RetryRequired
            || ($this->status === SyncStatus::Pending && $this->updated_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES)));
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
