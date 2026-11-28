<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DailyReportResource;
use App\Models\DailyReport;
use App\Services\DailyReports;
use App\Support\QueryDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private DailyReports $reports) {}

    /**
     * Closed business dates' daily reports, newest first.
     */
    public function index(): AnonymousResourceCollection
    {
        $page = DailyReport::orderByDesc('business_date')->paginate(25);
        $page->setCollection($page->getCollection()->map(fn (DailyReport $report) => [
            'business_date' => $report->business_date->toDateString(),
            ...DailyReports::fromSnapshot($report),
        ]));

        return DailyReportResource::collection($page);
    }

    /**
     * The saved report for a closed date, or live figures for the current business date.
     */
    public function show(string $date): DailyReportResource
    {
        [$day, $report] = $this->find($date);

        return new DailyReportResource(['business_date' => $day->toDateString(), ...$report]);
    }

    /**
     * The same report as CSV.
     */
    public function export(string $date): StreamedResponse
    {
        [$day, $report] = $this->find($date);

        return $this->reports->download($day, $report);
    }

    /**
     * @return array{0: CarbonImmutable, 1: array<string, int|string>}
     */
    private function find(string $date): array
    {
        $day = QueryDate::parse($date);
        $report = $day ? $this->reports->forDate($day) : null;

        abort_if($report === null, 404);

        return [$day, $report];
    }
}
