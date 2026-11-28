<?php

namespace App\Services;

use App\Models\DailyReport;
use App\Models\Property;
use App\Support\Money;
use Carbon\CarbonInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Daily report figures: the saved snapshot for a closed date, or live figures for the current business date.
 */
class DailyReports
{
    public function __construct(private DailySummary $summary) {}

    /**
     * @return array<string, int|string>|null status ('closed' or 'open') plus the DailyReport::METRICS, or null for any other date
     */
    public function forDate(CarbonInterface $date): ?array
    {
        $snapshot = DailyReport::whereDate('business_date', $date)->first();

        if ($snapshot) {
            return self::fromSnapshot($snapshot);
        }

        if ($date->isSameDay(Property::current()->business_date)) {
            return ['status' => 'open', ...$this->summary->for($date)];
        }

        return null;
    }

    /**
     * @return array<string, int|string>
     */
    public static function fromSnapshot(DailyReport $snapshot): array
    {
        return ['status' => 'closed', ...$snapshot->only(DailyReport::METRICS)];
    }

    /**
     * The report as a CSV download, the same for the web page and the API.
     *
     * @param  array<string, int|string>  $report
     */
    public function download(CarbonInterface $date, array $report): StreamedResponse
    {
        $rows = $this->csvRows($date, $report);

        return response()->streamDownload(function () use ($rows) {
            foreach ($rows as $row) {
                echo implode(',', $row)."\n";
            }
        }, "daily-report-{$date->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The CSV export rows, header first.
     *
     * @param  array<string, int|string>  $report
     * @return list<array{0: string, 1: int|string}>
     */
    private function csvRows(CarbonInterface $date, array $report): array
    {
        $occupancy = $report['sellable_rooms'] > 0 ? (int) round($report['rooms_occupied'] / $report['sellable_rooms'] * 100) : 0;

        return [
            ['Metric', 'Value'],
            ['Business date', $date->toDateString()],
            ['Status', ucfirst((string) $report['status'])],
            ['Physical rooms', $report['physical_rooms']],
            ['Sellable rooms', $report['sellable_rooms']],
            ['Rooms occupied', $report['rooms_occupied']],
            ['Occupancy', "{$occupancy}%"],
            ['Arrivals', $report['arrivals']],
            ['Departures', $report['departures']],
            ['Payments taken', Money::decimal((int) $report['payments_taken'])],
        ];
    }
}
