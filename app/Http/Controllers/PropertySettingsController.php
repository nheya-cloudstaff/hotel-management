<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePropertySettingsRequest;
use App\Models\ActivityLog;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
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
        Property::current()->update($request->validated());

        ActivityLog::record($request->user(), "{$request->user()->name} updated property settings.");

        return back();
    }
}
