<?php

namespace App\Http\Controllers;

use App\Actions\Settings\UpdatePropertySettings;
use App\Http\Requests\UpdatePropertySettingsRequest;
use App\Http\Resources\PropertySettingsResource;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PropertySettingsController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('property-settings', [
            'settings' => (new PropertySettingsResource(Property::current()))->resolve(),
        ]);
    }

    public function update(UpdatePropertySettingsRequest $request, UpdatePropertySettings $updateSettings): RedirectResponse
    {
        $updateSettings->handle($request->user(), $request->validated());

        return back();
    }
}
