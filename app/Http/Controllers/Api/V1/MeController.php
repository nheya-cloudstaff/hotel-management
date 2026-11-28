<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /**
     * The signed-in user and the property they work at.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $property = Property::current();

        return response()->json(['data' => [
            'user' => new UserResource($request->user()),
            'property' => [
                'name' => $property->name,
                'location' => $property->location,
                'business_date' => $property->business_date->toDateString(),
                'timezone' => $property->timezone,
            ],
        ]]);
    }
}
