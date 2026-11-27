<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\RoomReadiness;
use App\Enums\SyncStatus;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SyncEvent;
use Carbon\CarbonInterface;

/**
 * Today's front desk workload for the overview dashboard.
 */
class FrontDeskOverview
{
    /**
     * @return array{kpis: array<string, int>, queue: list<array<string, mixed>>, attention: list<array<string, string>>}
     */
    public function for(CarbonInterface $businessDate, bool $includeChannelSyncs = false): array
    {
        $arrivals = Reservation::with(['guest', 'room'])->arrivingOn($businessDate)->orderBy('id')->get();
        $departures = Reservation::with(['guest', 'room'])->departingOn($businessDate)->orderBy('id')->get();

        return [
            'kpis' => [
                'in_house' => Reservation::where('status', ReservationStatus::CheckedIn)->count(),
                'sellable_rooms' => Room::sellableOn($businessDate)->count(),
                'arrivals_due' => $arrivals->count(),
                'departures_due' => $departures->count(),
                'turnover' => Room::whereIn('readiness', [RoomReadiness::Dirty, RoomReadiness::Cleaning])->count(),
            ],
            'queue' => [
                ...$arrivals->map(fn (Reservation $r) => $this->queueItem($r, 'arrival')),
                ...$departures->map(fn (Reservation $r) => $this->queueItem($r, 'departure')),
            ],
            'attention' => [
                ...$arrivals
                    ->reject(fn (Reservation $r) => $r->room->isReadyForArrival())
                    ->map(fn (Reservation $r) => [
                        'label' => "Room {$r->room->number} is {$r->room->readiness->value} — {$r->guest->name} arrives today",
                        'href' => route('housekeeping', absolute: false),
                    ]),
                ...($includeChannelSyncs ? $this->failedSyncs() : []),
            ],
        ];
    }

    /**
     * @return list<array{label: string, href: string}>
     */
    private function failedSyncs(): array
    {
        return SyncEvent::where('status', SyncStatus::RetryRequired)->orderBy('id')->get()
            ->map(fn (SyncEvent $event) => [
                'label' => "Suitescape PH sync {$event->reference} ({$event->event->value}) needs a retry",
                'href' => route('channel-manager', absolute: false),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function queueItem(Reservation $reservation, string $type): array
    {
        return [
            'id' => $reservation->id,
            'type' => $type,
            'guest' => $reservation->guest->name,
            'room' => $reservation->room->number,
        ];
    }
}
