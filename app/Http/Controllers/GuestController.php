<?php

namespace App\Http\Controllers;

use App\Actions\Guests\UpdateGuest;
use App\Http\Requests\UpdateGuestRequest;
use App\Http\Resources\GuestDetailResource;
use App\Http\Resources\GuestResource;
use App\Models\Guest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GuestController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $this->search($request);

        return Inertia::render('guests', [
            'search' => $search,
            'guests' => GuestResource::collection(Guest::directory($search)->get())->resolve(),
        ]);
    }

    public function show(Guest $guest): Response
    {
        return Inertia::render('guest', ['guest' => (new GuestDetailResource($guest->loadStayHistory()))->resolve()]);
    }

    public function update(UpdateGuestRequest $request, UpdateGuest $updateGuest, Guest $guest): RedirectResponse
    {
        $updateGuest->handle($request->user(), $guest, $request->validated());

        return back();
    }

    /**
     * The trimmed `search` query string; anything that isn't a string counts as no search.
     */
    private function search(Request $request): string
    {
        $search = $request->query('search');

        return is_string($search) ? trim($search) : '';
    }
}
