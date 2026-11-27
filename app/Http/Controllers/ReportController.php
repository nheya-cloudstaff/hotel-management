<?php

namespace App\Http\Controllers;

use App\Models\DailyReport;
use App\Models\Property;
use App\Services\DailySummary;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private DailySummary $summary) {}

    public function index(Request $request): Response
    {
        $date = $this->requestedDate($request);

        return Inertia::render('reports', [
            'date' => $date->toDateString(),
            'business_date' => Property::current()->business_date->toDateString(),
            'closed_dates' => DailyReport::orderByDesc('business_date')->pluck('business_date')->map->toDateString(),
            'report' => $this->report($date),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $date = $this->requestedDate($request);
        $report = $this->report($date);

        abort_if($report === null, 404);

        $occupancy = $report['sellable_rooms'] > 0 ? (int) round($report['rooms_occupied'] / $report['sellable_rooms'] * 100) : 0;
        $rows = [
            ['Metric', 'Value'],
            ['Business date', $date->toDateString()],
            ['Status', ucfirst($report['status'])],
            ['Physical rooms', $report['physical_rooms']],
            ['Sellable rooms', $report['sellable_rooms']],
            ['Rooms occupied', $report['rooms_occupied']],
            ['Occupancy', "{$occupancy}%"],
            ['Arrivals', $report['arrivals']],
            ['Departures', $report['departures']],
            ['Payments taken', Money::decimal($report['payments_taken'])],
        ];

        return response()->streamDownload(function () use ($rows) {
            foreach ($rows as $row) {
                echo implode(',', $row)."\n";
            }
        }, "daily-report-{$date->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function requestedDate(Request $request): CarbonImmutable
    {
        $value = $request->query('date');

        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        }

        return Property::current()->business_date->toImmutable();
    }

    /**
     * The saved snapshot for a closed date, live figures for the current business date, otherwise null.
     *
     * @return array<string, int|string>|null
     */
    private function report(CarbonImmutable $date): ?array
    {
        $snapshot = DailyReport::whereDate('business_date', $date)->first();

        if ($snapshot) {
            return ['status' => 'closed', ...$snapshot->only(DailyReport::METRICS)];
        }

        if ($date->isSameDay(Property::current()->business_date)) {
            return ['status' => 'open', ...$this->summary->for($date)];
        }

        return null;
    }
}
