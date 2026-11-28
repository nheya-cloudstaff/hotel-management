<?php

namespace App\Http\Resources;

use App\Models\ChannelSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The connection status. The API key and webhook secret are never returned, only whether they are set.
 *
 * @mixin ChannelSetting
 */
class ChannelSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'base_url' => $this->base_url,
            'enabled' => $this->enabled,
            'api_key_set' => $this->hasApiKey(),
            'webhook_secret_set' => $this->hasWebhookSecret(),
        ];
    }
}
