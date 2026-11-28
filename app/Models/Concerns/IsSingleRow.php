<?php

namespace App\Models\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A settings table with exactly one row, guarded by a unique `singleton` column.
 */
trait IsSingleRow
{
    /**
     * @return array<string, mixed>
     */
    abstract protected static function newRowAttributes(): array;

    public static function current(): static
    {
        $existing = static::query()->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return static::query()->create(static::newRowAttributes());
        } catch (UniqueConstraintViolationException) {
            // A concurrent first request created it. A locking read sees that committed row even inside a
            // transaction whose snapshot predates it (firstOrCreate's plain re-read would not).
            return static::query()->lockForUpdate()->firstOrFail();
        }
    }
}
