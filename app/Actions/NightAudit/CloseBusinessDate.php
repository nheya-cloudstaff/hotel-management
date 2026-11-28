<?php

namespace App\Actions\NightAudit;

use App\Models\ActivityLog;
use App\Models\DailyReport;
use App\Models\FolioEntry;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use App\Services\DailySummary;
use App\Services\NightAudit;
use App\Services\ReservationGuard;
use App\Services\Suitescape\ChannelSync;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes the reviewed business date: saves its daily report and moves the property to the next day.
 */
class CloseBusinessDate
{
    public function __construct(private NightAudit $audit, private DailySummary $summary, private ChannelSync $channel) {}

    /**
     * @param  string  $reviewedDate  the Y-m-d business date the manager reviewed before closing
     */
    public function handle(User $actor, string $reviewedDate): DailyReport
    {
        $report = DB::transaction(function () use ($actor, $reviewedDate) {
            // The locking read comes first, so every read below sees data committed by any earlier close.
            $property = Property::query()->lockForUpdate()->firstOrFail();
            $businessDate = $property->business_date;

            // A second (double-submitted) close finds the date already moved on instead of closing the next day.
            if ($businessDate->toDateString() !== $reviewedDate) {
                throw ValidationException::withMessages(['close' => 'This business date has already been closed.']);
            }

            $blockers = $this->audit->blockers(...$this->audit->pending($businessDate));
            if ($blockers !== []) {
                throw ValidationException::withMessages(['close' => $blockers]);
            }

            // Payments wait on the property lock (ReservationGuard::lockForPayment), so every committed payment is visible here
            // and later payments get higher ids than this watermark.
            $watermark = (int) FolioEntry::max('id');

            $report = DailyReport::create([
                'business_date' => $businessDate,
                ...$this->summary->for($businessDate, $watermark),
                'last_folio_entry_id' => $watermark,
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ]);

            $nextDate = $businessDate->copy()->addDay();
            $property->update(['business_date' => $nextDate]);
            Room::syncAllInventoryStatuses($nextDate);
            $this->channel->businessDateChanged();

            return $report;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} closed business date {$report->business_date->format('M j, Y')}.");

        return $report;
    }
}
