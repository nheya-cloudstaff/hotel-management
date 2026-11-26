<?php

namespace App\Http\Controllers;

use App\Services\RoomCalendar;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request, RoomCalendar $calendar): Response
    {
        return Inertia::render('overview', [
            'calendar' => $calendar->week($request->query('start')),
        ]);
    }
}
