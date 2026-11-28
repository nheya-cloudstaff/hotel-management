<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePropertySettingsRequest;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Services\ReservationGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PropertySettingsController extends Controller
{
    public function show(): Response
    {
        $property = Property::current();

        return Inertia::render('property-settings', [
            'settings' => [
                ...$property->only(array_keys(Property::DEFAULTS)),
                'business_date' => $property->business_date->toDateString(),
            ],
        ]);
    }

    public function update(UpdatePropertySettingsRequest $request): RedirectResponse
    {
        // Locked, so concurrent saves don't interleave field by field, and the save waits for a night audit close.
        DB::transaction(
            fn () => Property::query()->lockForUpdate()->firstOrFail()->update($request->validated()),
            ReservationGuard::ATTEMPTS,
        );

        ActivityLog::record($request->user(), "{$request->user()->name} updated property settings.");

        return back();
    }
}
