<?php

namespace App\Actions\Channel;

use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\SyncEvent;
use App\Models\User;
use App\Services\Suitescape\ChannelSync;
use Illuminate\Validation\ValidationException;

/**
 * Queues a failed (or stuck) sync again. It carries on with whatever automatic backoff is left.
 */
class RetrySync
{
    public function __construct(private ChannelSync $sync) {}

    public function handle(User $actor, SyncEvent $syncEvent): SyncEvent
    {
        if (! ChannelSetting::current()->isActive()) {
            throw ValidationException::withMessages(['sync_event' => 'Enable the Suitescape PH channel before retrying.']);
        }

        if (! $this->sync->retry($syncEvent)) {
            throw ValidationException::withMessages(['sync_event' => 'Only failed or stuck syncs can be retried.']);
        }

        ActivityLog::record($actor, "{$actor->name} retried Suitescape PH sync {$syncEvent->reference}.");

        return $syncEvent->refresh();
    }
}
