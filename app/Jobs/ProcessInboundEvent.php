<?php

namespace App\Jobs;

use App\Enums\SyncStatus;
use App\Models\SyncEvent;
use App\Services\Suitescape\InboundReservationProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Re-applies a stored inbound Suitescape PH event after a manager presses Retry sync.
 */
class ProcessInboundEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public SyncEvent $event, public string $token) {}

    public function handle(InboundReservationProcessor $processor): void
    {
        $event = $this->event->fresh();

        if ($event === null || $event->status === SyncStatus::Synced || $event->job_token !== $this->token) {
            return;
        }

        $processor->process($event);
    }

    public function failed(?Throwable $exception): void
    {
        SyncEvent::whereKey($this->event->id)->where('job_token', $this->token)->where('status', '!=', SyncStatus::Synced)
            // A generic reason only: last_error can be echoed back to Suitescape PH on a redelivery.
            ->update(['status' => SyncStatus::RetryRequired, 'last_error' => 'The event could not be processed.']);
    }
}
