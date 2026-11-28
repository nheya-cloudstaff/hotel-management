<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Guests\UpdateGuest;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateGuestRequest;
use App\Http\Resources\GuestDetailResource;
use App\Http\Resources\GuestResource;
use App\Models\Guest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GuestController extends Controller
{
    /**
     * Guests by name with their latest stay. `search` matches part of the name, ignoring case.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->query('search');

        return GuestResource::collection(
            Guest::directory(is_string($search) ? trim($search) : '')->paginate(25)->withQueryString(),
        );
    }

    /**
     * A guest's contact details and every stay, newest first.
     */
    public function show(Guest $guest): GuestDetailResource
    {
        return new GuestDetailResource($guest->loadStayHistory());
    }

    /**
     * Update the guest's name, email and phone. Names must be unique.
     */
    public function update(UpdateGuestRequest $request, UpdateGuest $updateGuest, Guest $guest): GuestDetailResource
    {
        return new GuestDetailResource($updateGuest->handle($request->user(), $guest, $request->validated())->loadStayHistory());
    }
}
