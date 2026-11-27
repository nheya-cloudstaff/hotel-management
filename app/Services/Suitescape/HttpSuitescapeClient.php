<?php

namespace App\Services\Suitescape;

use App\Models\ChannelSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpSuitescapeClient implements SuitescapeClient
{
    public function pushAvailability(string $listingId, string $idempotencyKey, array $payload): void
    {
        $this->put('v1/listings/'.rawurlencode($listingId).'/availability', $idempotencyKey, $payload);
    }

    public function pushRate(string $listingId, string $idempotencyKey, array $payload): void
    {
        $this->put('v1/listings/'.rawurlencode($listingId).'/rate', $idempotencyKey, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function put(string $path, string $idempotencyKey, array $payload): void
    {
        $settings = ChannelSetting::current();

        try {
            $response = Http::baseUrl(rtrim((string) $settings->base_url, '/'))
                ->withToken((string) $settings->api_key)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->acceptJson()
                ->timeout(10)
                ->put($path, $payload);
        } catch (ConnectionException $e) {
            throw new SuitescapeException("Could not reach Suitescape PH: {$e->getMessage()}", previous: $e);
        }

        if (! $response->successful()) {
            throw new SuitescapeException("Suitescape PH responded {$response->status()}: ".mb_substr($response->body(), 0, 200));
        }
    }
}
