<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\InventoryStatus;
use App\Enums\ReservationStatus;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class RoomCalendar
{
    private const DAYS = 7;

    /**
     * Weekly grid of rooms and the bars (stays or out-of-service periods) that cover each day.
     *
     * @return array<string, mixed>
     */
    public function week(mixed $start): array
    {
        $today = Property::current()->business_date->toImmutable();
        $first = $this->parseDate($start) ?? $today->subDays(2);
        $end = $first->addDays(self::DAYS);

        $reservations = Reservation::with('guest')
            ->holdingNights($first->toDateString(), $end->toDateString())
            ->orderBy('check_in')
            ->get()
            ->groupBy('room_id');

        return [
            'days' => collect(range(0, self::DAYS - 1))->map(fn (int $i) => $first->addDays($i)->toDateString())->all(),
            'today' => $today->toDateString(),
            'previous' => $first->subDays(self::DAYS)->toDateString(),
            'next' => $end->toDateString(),
            'rooms' => Room::with('roomType')->orderBy('number')->get()->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'room_type' => $room->roomType->name,
                'bars' => [
                    ...$this->reservationBars($reservations->get($room->id, collect()), $first),
                    ...$this->outOfServiceBars($room, $first, $today),
                ],
            ])->all(),
        ];
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value);
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return list<array<string, mixed>>
     */
    private function reservationBars(Collection $reservations, CarbonImmutable $first): array
    {
        return $reservations->map(function (Reservation $reservation) use ($first) {
            $start = max(0, $this->dayIndex($first, $reservation->check_in->toImmutable()));
            $end = min(self::DAYS, $this->dayIndex($first, $reservation->check_out->toImmutable()));

            return [
                'kind' => 'reservation',
                'id' => $reservation->id,
                'label' => $reservation->guest->name,
                'start' => $start,
                'span' => $end - $start,
                'tone' => match (true) {
                    $reservation->status === ReservationStatus::CheckedIn => 'checked_in',
                    $reservation->source === BookingSource::Suitescape => 'suitescape',
                    default => 'direct',
                },
                'check_in' => $reservation->check_in->toDateString(),
                'check_out' => $reservation->check_out->toDateString(),
                'status' => $reservation->status->value,
            ];
        })->values()->all();
    }

    /**
     * Until maintenance work orders carry dates, an out-of-service room is blocked from the business date on.
     *
     * @return list<array<string, mixed>>
     */
    private function outOfServiceBars(Room $room, CarbonImmutable $first, CarbonImmutable $today): array
    {
        if ($room->inventory_status !== InventoryStatus::OutOfService) {
            return [];
        }

        $start = max(0, $this->dayIndex($first, $today));

        if ($start >= self::DAYS) {
            return [];
        }

        return [[
            'kind' => 'out_of_service',
            'label' => 'Out of service',
            'start' => $start,
            'span' => self::DAYS - $start,
            'tone' => 'out_of_service',
        ]];
    }

    private function dayIndex(CarbonImmutable $first, CarbonImmutable $date): int
    {
        return (int) $first->diffInDays($date, false);
    }
}
