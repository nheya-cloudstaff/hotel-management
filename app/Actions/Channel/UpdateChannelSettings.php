<?php

namespace App\Actions\Channel;

use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Saves the Suitescape PH connection. The API key and webhook secret are write-only: a blank value keeps the stored one.
 */
class UpdateChannelSettings
{
    /**
     * @param  array{base_url?: string|null, api_key?: string|null, webhook_secret?: string|null, enabled: bool}  $data
     */
    public function handle(User $actor, array $data): ChannelSetting
    {
        $changes = ['base_url' => $data['base_url'] ?? null, 'enabled' => $data['enabled']];

        foreach (['api_key', 'webhook_secret'] as $secret) {
            if (filled($data[$secret] ?? null)) {
                $changes[$secret] = $data[$secret];
            }
        }

        // Locked, so a concurrent save can't leave a mix of two managers' forms (update() only writes dirty fields).
        $settings = DB::transaction(function () use ($changes) {
            $settings = ChannelSetting::query()->lockForUpdate()->firstOrFail();
            $settings->forgetUndecryptableSecrets();
            $settings->update($changes);

            return $settings;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} updated the Suitescape PH channel settings.");

        return $settings;
    }
}
