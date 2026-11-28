<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Settings\UpdatePropertySettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePropertySettingsRequest;
use App\Http\Resources\PropertySettingsResource;
use App\Models\Property;

class PropertySettingsController extends Controller
{
    /**
     * The property settings and the current business date.
     */
    public function show(): PropertySettingsResource
    {
        return new PropertySettingsResource(Property::current());
    }

    /**
     * Save the property settings. The business date can't be changed here; only the night audit moves it.
     */
    public function update(UpdatePropertySettingsRequest $request, UpdatePropertySettings $updateSettings): PropertySettingsResource
    {
        return new PropertySettingsResource($updateSettings->handle($request->user(), $request->validated()));
    }
}
