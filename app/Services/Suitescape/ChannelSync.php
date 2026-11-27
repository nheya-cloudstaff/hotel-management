<?php

namespace App\Services\Suitescape;

use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Jobs\ProcessInboundEvent;
use App\Jobs\PushSyncEvent;
use App\Models\ChannelSetting;
use App\Models\RoomType;
use App\Models\SyncEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Queues outbound Suitescape PH pushes for mapped room types while the channel is enabled, and re-runs failed
 * sync events (outbound pushes or stored inbound events) on Retry sync.
 */
class ChannelSync
{
    /**
     * @param  iterable<int>  $roomTypeIds
     */
    public function availabilityChanged(iterable $roomTypeIds): void
    {
        foreach (RoomType::whereIn('id', collect($roomTypeIds)->filter()->unique())->get() as $roomType) {
            $this->queue($roomType, SyncEventType::Availability);
        }
    }

    public function rateChanged(RoomType $roomType): void
    {
        $this->queue($roomType, SyncEventType::Rate);
    }

    public function fullPush(RoomType $roomType): void
    {
        $this->queue($roomType, SyncEventType::Availability);
        $this->queue($roomType, SyncEventType::Rate);
    }

    private function queue(RoomType $roomType, SyncEventType $type): void
    {
        if ($roomType->listing_id === null || ! ChannelSetting::current()->isActive()) {
            return;
        }

        $token = (string) Str::uuid();
        $event = SyncEvent::create([
            'event' => $type,
            'room_type_id' => $roomType->id,
            'status' => SyncStatus::Pending,
            'job_token' => $token,
        ]);

        // Queue only once the surrounding transaction commits, so the job sees the change (or never runs if it rolls back).
        DB::afterCommit(fn () => $this->dispatch($event, $token));
    }

    /**
     * Claim a failed (or stale Pending) event and start a new job chain for it. Status and token change in one
     * statement, so an older chain waking up in between sees the new token and stands down.
     */
    public function retry(SyncEvent $event): bool
    {
        $token = (string) Str::uuid();

        $claimed = SyncEvent::whereKey($event->id)
            ->retryable()
            ->update(['status' => SyncStatus::Pending, 'job_token' => $token, 'updated_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $this->dispatch($event, $token);

        return true;
    }

    /**
     * A queue that cannot take the job must not fail the change that triggered it: record it as retryable instead.
     */
    private function dispatch(SyncEvent $event, string $token): void
    {
        try {
            $event->isInbound()
                ? ProcessInboundEvent::dispatch($event, $token)
                : PushSyncEvent::dispatch($event, $token);
        } catch (Throwable $e) {
            report($e);

            try {
                SyncEvent::whereKey($event->id)->where('job_token', $token)
                    ->update(['status' => SyncStatus::RetryRequired, 'last_error' => 'The sync could not be queued.']);
            } catch (Throwable $e) {
                // The change itself is saved; the event stays Pending and becomes retryable once stale.
                report($e);
            }
        }
    }

    /**
     * The availability window moves with the business date, so every mapped room type is re-pushed.
     */
    public function businessDateChanged(): void
    {
        $this->availabilityChanged(RoomType::whereNotNull('listing_id')->pluck('id'));
    }
}
