<?php

namespace App\Services;

use App\Enums\FolioEntryType;
use App\Enums\ReservationStatus;
use App\Models\DailyReport;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonInterface;

/**
 * The daily operations figures for a business date.
 */
class DailySummary
{
    /**
     * Live (unsaved) figures. Payments count from the previous report's watermark up to $upToFolioEntryId (or everything so far).
     *
     * @return array{physical_rooms: int, sellable_rooms: int, rooms_occupied: int, arrivals: int, departures: int, payments_taken: int}
     */
    public function for(CarbonInterface $businessDate, ?int $upToFolioEntryId = null): array
    {
        return [
            'physical_rooms' => Room::count(),
            'sellable_rooms' => Room::sellableOn($businessDate)->count(),
            'rooms_occupied' => Reservation::where('status', ReservationStatus::CheckedIn)->count(),
            'arrivals' => Reservation::whereDate('check_in', $businessDate)
                ->whereIn('status', [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut])->count(),
            'departures' => Reservation::whereDate('check_out', $businessDate)
                ->where('status', ReservationStatus::CheckedOut)->count(),
            'payments_taken' => $this->paymentsSinceLastClose($upToFolioEntryId),
        ];
    }

    /**
     * Payment entries after the previous report's watermark (all payments if the audit has never run).
     */
    private function paymentsSinceLastClose(?int $upToFolioEntryId): int
    {
        $after = (int) DailyReport::max('last_folio_entry_id');

        return (int) FolioEntry::where('type', FolioEntryType::Payment)
            ->where('id', '>', $after)
            ->when($upToFolioEntryId !== null, fn ($query) => $query->where('id', '<=', $upToFolioEntryId))
            ->sum('amount');
    }
}
