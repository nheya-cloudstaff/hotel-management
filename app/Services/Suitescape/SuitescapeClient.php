<?php

namespace App\Services\Suitescape;

/**
 * Outbound calls to the Suitescape PH API (see docs/suitescape-api.md).
 * Implementations throw SuitescapeException when the push is not accepted.
 */
interface SuitescapeClient
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function pushAvailability(string $listingId, string $idempotencyKey, array $payload): void;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function pushRate(string $listingId, string $idempotencyKey, array $payload): void;
}
