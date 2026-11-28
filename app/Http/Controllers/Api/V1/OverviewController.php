<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\FrontDeskOverview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OverviewController extends Controller
{
    /**
     * KPIs, the front desk queue and what needs attention on the business date. Failed channel syncs are only listed
     * for users who can open the channel manager. The weekly calendar is at /reservations/calendar.
     */
    public function __invoke(Request $request, FrontDeskOverview $overview): JsonResource
    {
        return JsonResource::make($overview->for(Property::current()->business_date, $request->user()->role->canAccess(Module::ChannelManager)));
    }
}
