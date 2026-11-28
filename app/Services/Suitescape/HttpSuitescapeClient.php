<?php

namespace App\Services\Suitescape;

use App\Models\ChannelSetting;
use App\Support\PublicUrl;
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

        // Checked again at send time, because the host's DNS can change after the URL was saved. This narrows,
        // but does not close, DNS rebinding between this check and the connection.
        if (app()->isProduction() && ! PublicUrl::isPublic((string) $settings->base_url)) {
            throw new SuitescapeException('The Suitescape PH base URL must use HTTPS and point to a public address.');
        }

        try {
            $response = Http::baseUrl(rtrim((string) $settings->base_url, '/'))
                ->withToken((string) $settings->api_key)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->acceptJson()
                // A redirect could send the request (and API key) to a host the public-address check never saw.
                ->withoutRedirecting()
                ->timeout(10)
                ->put($path, $payload);
        } catch (ConnectionException $e) {
            // The underlying error can describe internal hosts, so only a generic reason is stored and shown.
            report($e);

            throw new SuitescapeException('Could not reach Suitescape PH.', previous: $e);
        }

        if (! $response->successful()) {
            // The response body is never stored: it would reflect whatever the base URL points at.
            throw new SuitescapeException("Suitescape PH responded {$response->status()}.");
        }
    }
}
