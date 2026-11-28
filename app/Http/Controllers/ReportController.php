<?php

namespace App\Http\Controllers;

use App\Models\DailyReport;
use App\Models\Property;
use App\Services\DailyReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private DailyReports $reports) {}

    public function index(Request $request): Response
    {
        $date = $this->requestedDate($request);

        return Inertia::render('reports', [
            'date' => $date->toDateString(),
            'business_date' => Property::current()->business_date->toDateString(),
            'closed_dates' => DailyReport::orderByDesc('business_date')->pluck('business_date')->map->toDateString(),
            'report' => $this->reports->forDate($date),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $date = $this->requestedDate($request);
        $report = $this->reports->forDate($date);

        abort_if($report === null, 404);

        return $this->reports->download($date, $report);
    }

    private function requestedDate(Request $request): CarbonImmutable
    {
        $value = $request->query('date');

        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        }

        return Property::current()->business_date->toImmutable();
    }
}
