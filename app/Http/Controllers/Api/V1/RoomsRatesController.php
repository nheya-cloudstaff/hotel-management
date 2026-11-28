<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Rooms\UpdateRoomTypeRate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateApiRoomTypeRateRequest;
use App\Http\Resources\RoomResource;
use App\Http\Resources\RoomTypeResource;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoomsRatesController extends Controller
{
    /**
     * Rooms by number with their type, base rate, readiness and inventory status.
     */
    public function rooms(): AnonymousResourceCollection
    {
        return RoomResource::collection(Room::with('roomType')->orderBy('number')->paginate(100));
    }

    /**
     * Room types by name with their base rate.
     */
    public function roomTypes(): AnonymousResourceCollection
    {
        return RoomTypeResource::collection(RoomType::orderBy('name')->get());
    }

    /**
     * Change a room type's base rate. `base_rate` is in centavos.
     */
    public function updateRate(UpdateApiRoomTypeRateRequest $request, UpdateRoomTypeRate $updateRate, RoomType $roomType): RoomTypeResource
    {
        return new RoomTypeResource($updateRate->handle($request->user(), $roomType, $request->centavos()));
    }
}
