<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Models\Property;
use App\Services\FrontDeskOverview;
use App\Services\RoomCalendar;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request, RoomCalendar $calendar, FrontDeskOverview $overview): Response
    {
        return Inertia::render('overview', [
            ...$overview->for(Property::current()->business_date, $request->user()->role->canAccess(Module::ChannelManager)),
            'calendar' => $calendar->week($request->query('start')),
        ]);
    }
}
