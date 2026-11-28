<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class QueryDate
{
    /**
     * A real Y-m-d calendar date from untrusted query input (which may be an array), or null.
     */
    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        // Rejects dates PHP would roll over, e.g. 2026-02-31.
        return $date->format('Y-m-d') === $value ? $date : null;
    }
}
