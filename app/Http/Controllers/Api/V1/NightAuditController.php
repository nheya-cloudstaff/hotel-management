<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\NightAudit\CloseBusinessDate;
use App\Actions\NightAudit\MarkNoShow;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloseBusinessDateRequest;
use App\Http\Resources\DailyReportResource;
use App\Http\Resources\ReservationDetailResource;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\DailyReports;
use App\Services\NightAudit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NightAuditController extends Controller
{
    /**
     * The business date, departures awaiting checkout, arrivals awaiting check-in, and what blocks the close.
     */
    public function index(NightAudit $audit): JsonResource
    {
        return JsonResource::make($audit->overview(Property::current()->business_date));
    }

    /**
     * Close the reviewed `business_date`: save its daily report and move to the next day. Refused while stays are
     * pending or when the date has already been closed.
     */
    public function close(CloseBusinessDateRequest $request, CloseBusinessDate $closeBusinessDate): JsonResource
    {
        $report = $closeBusinessDate->handle($request->user(), $request->validated('business_date'));

        return JsonResource::make([
            // From the closed report, not a re-read: another close could commit before this response is built.
            'business_date' => $report->business_date->copy()->addDay()->toDateString(),
            'report' => (new DailyReportResource(['business_date' => $report->business_date->toDateString(), ...DailyReports::fromSnapshot($report)]))->resolve(),
        ]);
    }

    /**
     * Mark a confirmed arrival due on the business date as a no-show.
     */
    public function noShow(Request $request, MarkNoShow $markNoShow, Reservation $reservation): ReservationDetailResource
    {
        return new ReservationDetailResource($markNoShow->handle($request->user(), $reservation)->loadMissing(['guest', 'room.roomType']));
    }
}
