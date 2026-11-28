<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Property;
use App\Support\QueryDate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The activity log, newest first, optionally narrowed to one day (in the property's time zone) and one staff member.
 */
class ActivityFeed
{
    /**
     * The filters that apply; values that aren't a real Y-m-d date or a user id are ignored.
     *
     * @return array{date: string|null, user: int|null}
     */
    public function filters(mixed $date, mixed $user): array
    {
        return [
            'date' => QueryDate::parse($date)?->toDateString(),
            'user' => is_string($user) && ctype_digit($user) ? (int) $user : null,
        ];
    }

    /**
     * @param  array{date: string|null, user: int|null}  $filters
     * @return LengthAwarePaginator<int, array{id: int, time: string, actor: string|null, description: string}>
     */
    public function entries(array $filters): LengthAwarePaginator
    {
        $timezone = Property::current()->timezone;
        $day = $filters['date'] ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], $timezone) : null;

        return ActivityLog::with('user')
            // Timestamps are stored in the app time zone; the day boundaries are in the property's.
            ->when($day, fn ($query) => $query->whereBetween('created_at', [
                $day->startOfDay()->setTimezone(config('app.timezone')),
                $day->endOfDay()->setTimezone(config('app.timezone')),
            ]))
            ->when($filters['user'], fn ($query) => $query->where('user_id', $filters['user']))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (ActivityLog $entry) => [
                'id' => $entry->id,
                'time' => $entry->created_at->setTimezone($timezone)->toIso8601String(),
                'actor' => $entry->user?->name,
                'description' => $entry->description,
            ]);
    }
}
