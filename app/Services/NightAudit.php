<?php

namespace App\Services;

use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * What stands between the business date and its close: departures awaiting checkout and arrivals awaiting check-in.
 */
class NightAudit
{
    /**
     * @return array{0: Collection<int, Reservation>, 1: Collection<int, Reservation>} departures awaiting checkout, arrivals awaiting check-in
     */
    public function pending(CarbonInterface $businessDate): array
    {
        return [
            Reservation::with(['guest', 'room'])->departingOn($businessDate)->orderBy('id')->get(),
            Reservation::with(['guest', 'room'])->arrivingOn($businessDate)->orderBy('id')->get(),
        ];
    }

    /**
     * Departures still awaiting checkout, then arrivals still awaiting check-in.
     *
     * @param  Collection<int, Reservation>  $departures
     * @param  Collection<int, Reservation>  $arrivals
     * @return list<string>
     */
    public function blockers(Collection $departures, Collection $arrivals): array
    {
        return [
            ...$departures->map(fn (Reservation $r) => "{$r->guest->name} (room {$r->room->number}) has not checked out."),
            ...$arrivals->map(fn (Reservation $r) => "{$r->guest->name} (room {$r->room->number}) has not checked in."),
        ];
    }

    /**
     * The business date with its pending stays and blockers, as the night audit screen shows them.
     *
     * @return array{business_date: string, departures: list<array{id: int, guest: string, room: string}>, arrivals: list<array{id: int, guest: string, room: string}>, blockers: list<string>}
     */
    public function overview(CarbonInterface $businessDate): array
    {
        [$departures, $arrivals] = $this->pending($businessDate);

        return [
            'business_date' => $businessDate->toDateString(),
            'departures' => $this->rows($departures),
            'arrivals' => $this->rows($arrivals),
            'blockers' => $this->blockers($departures, $arrivals),
        ];
    }

    /**
     * @param  Collection<int, Reservation>  $stays
     * @return list<array{id: int, guest: string, room: string}>
     */
    private function rows(Collection $stays): array
    {
        return $stays->map(fn (Reservation $r) => ['id' => $r->id, 'guest' => $r->guest->name, 'room' => $r->room->number])->all();
    }
}
