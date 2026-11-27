<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $timezone = Property::current()->timezone;
        $date = $this->date($request->query('date'), $timezone);
        $userId = $this->userId($request->query('user'));

        $entries = ActivityLog::with('user')
            // Timestamps are stored in the app time zone; the day boundaries are in the property's.
            ->when($date, fn ($query) => $query->whereBetween('created_at', [
                $date->startOfDay()->setTimezone(config('app.timezone')),
                $date->endOfDay()->setTimezone(config('app.timezone')),
            ]))
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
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

        return Inertia::render('activity-log', [
            'entries' => $entries,
            'filters' => ['date' => $date?->toDateString(), 'user' => $userId],
            'staff' => User::orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
        ]);
    }

    /**
     * A Y-m-d day in the property's time zone; anything else is ignored.
     */
    private function date(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || ! CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        // Reject dates that would roll over, e.g. 2026-02-31.
        return $date->format('Y-m-d') === $value ? $date : null;
    }

    private function userId(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
