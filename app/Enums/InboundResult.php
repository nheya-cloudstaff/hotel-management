<?php

namespace App\Enums;

/**
 * The outcome of applying an inbound Suitescape PH event, as reported back in the webhook response.
 */
enum InboundResult: string
{
    case Synced = 'synced';
    case Duplicate = 'duplicate';
    case Superseded = 'superseded';
    case RetryRequired = 'retry_required';

    public function httpStatus(): int
    {
        return $this === self::RetryRequired ? 409 : 200;
    }
}
