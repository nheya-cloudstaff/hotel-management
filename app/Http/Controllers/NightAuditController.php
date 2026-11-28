<?php

namespace App\Http\Controllers;

use App\Actions\NightAudit\CloseBusinessDate;
use App\Actions\NightAudit\MarkNoShow;
use App\Http\Requests\CloseBusinessDateRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\NightAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NightAuditController extends Controller
{
    public function index(NightAudit $audit): Response
    {
        return Inertia::render('night-audit', $audit->overview(Property::current()->business_date));
    }

    public function close(CloseBusinessDateRequest $request, CloseBusinessDate $closeBusinessDate): RedirectResponse
    {
        $closeBusinessDate->handle($request->user(), $request->validated('business_date'));

        return back();
    }

    public function noShow(Request $request, MarkNoShow $markNoShow, Reservation $reservation): RedirectResponse
    {
        $markNoShow->handle($request->user(), $reservation);

        return back();
    }
}
