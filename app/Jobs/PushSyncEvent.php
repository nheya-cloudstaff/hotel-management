<?php

namespace App\Jobs;

use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Models\ChannelSetting;
use App\Models\Property;
use App\Models\SyncEvent;
use App\Services\Suitescape\AvailabilityCalculator;
use App\Services\Suitescape\SuitescapeClient;
use App\Services\Suitescape\SuitescapeException;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Sends one sync event to Suitescape PH. Payloads are built at send time so they reflect the latest state.
 */
class PushSyncEvent implements ShouldQueue
{
    use Queueable;

    public function __construct(public SyncEvent $event, public string $token) {}

    /**
     * The event's own attempt counter decides backoff retries; waiting behind another push for the same room type
     * must not use them up, so the job is bounded by time instead of by tries.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    /**
     * Pushes for one room type run one at a time, so availability built later is also delivered later.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("suitescape-room-type-{$this->event->room_type_id}"))->releaseAfter(30)->expireAfter(120)];
    }

    public function handle(SuitescapeClient $client, AvailabilityCalculator $availability): void
    {
        $event = $this->event->fresh(['roomType']);

        // Stand down if the event already synced or a manual retry started a newer job chain.
        if ($event === null || $event->status === SyncStatus::Synced || $event->job_token !== $this->token) {
            return;
        }

        if (! ChannelSetting::current()->isActive()) {
            $this->markFailed($event, 'The Suitescape PH channel is disabled.');

            return;
        }

        $listing = $event->roomType?->listing_id;
        if ($listing === null) {
            $this->markFailed($event, 'The room type is no longer mapped to a Suitescape PH listing.');

            return;
        }

        $event->increment('attempts');
        $idempotencyKey = "{$event->reference}-{$event->attempts}";

        try {
            match ($event->event) {
                SyncEventType::Rate => $client->pushRate($listing, $idempotencyKey, [
                    'reference' => $event->reference,
                    'currency' => 'PHP',
                    'base_rate' => Money::decimal($event->roomType->base_rate),
                ]),
                SyncEventType::Availability => $client->pushAvailability($listing, $idempotencyKey, [
                    'reference' => $event->reference,
                    ...$availability->window($event->roomType, Property::current()->business_date->toImmutable()),
                ]),
            };
        } catch (Throwable $e) {
            // SuitescapeException messages are written to be shown; anything else is logged and stored generically,
            // because last_error is visible on the Channel manager page and in the API.
            if (! $e instanceof SuitescapeException) {
                report($e);
            }

            $this->markFailed($event, $e instanceof SuitescapeException ? $e->getMessage() : 'The sync could not be sent.');

            $delay = SyncEvent::BACKOFF[$event->attempts - 1] ?? null;
            if ($delay !== null) {
                $this->release($delay);
            }

            return;
        }

        $event->update(['status' => SyncStatus::Synced, 'last_error' => null, 'synced_at' => now()]);
    }

    /**
     * The worker gave up (e.g. an error outside the push, or too many overlap releases): leave the event retryable.
     */
    public function failed(?Throwable $exception): void
    {
        // The worker has already reported the exception; its details stay out of the visible last_error.
        $this->markFailed($this->event, 'The sync job failed.');
    }

    private function markFailed(SyncEvent $event, string $error): void
    {
        // Only the current job chain may mark the event, and never once another attempt has synced it.
        SyncEvent::whereKey($event->id)
            ->where('job_token', $this->token)
            ->where('status', '!=', SyncStatus::Synced)
            ->update(['status' => SyncStatus::RetryRequired, 'last_error' => mb_substr($error, 0, 500)]);
    }
}
