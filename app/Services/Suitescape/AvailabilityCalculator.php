<?php

namespace App\Services\Suitescape;

use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\WorkOrder;
use Carbon\CarbonImmutable;

/**
 * Rooms of a type that can still be sold, night by night.
 */
class AvailabilityCalculator
{
    public const NIGHTS = 30;

    /**
     * The availability payload window: start date, exclusive end date and one entry per night.
     *
     * @return array{start_date: string, end_date: string, nights: list<array{date: string, available: int}>}
     */
    public function window(RoomType $roomType, CarbonImmutable $from): array
    {
        return [
            'start_date' => $from->toDateString(),
            'end_date' => $from->addDays(self::NIGHTS)->toDateString(),
            'nights' => $this->nights($roomType, $from),
        ];
    }

    /**
     * @return list<array{date: string, available: int}>
     */
    public function nights(RoomType $roomType, CarbonImmutable $from, int $nights = self::NIGHTS): array
    {
        $to = $from->addDays($nights);
        $roomIds = $roomType->rooms()->pluck('id');

        $stays = Reservation::whereIn('room_id', $roomIds)->holdingNights($from->toDateString(), $to->toDateString())->get(['room_id', 'check_in', 'check_out']);
        $orders = WorkOrder::whereIn('room_id', $roomIds)->blockingNights($from->toDateString(), $to->toDateString())
            ->get(['room_id', 'out_of_service_from', 'out_of_service_through']);

        return collect(range(0, $nights - 1))->map(function (int $offset) use ($from, $roomIds, $stays, $orders) {
            $night = $from->addDays($offset);

            $taken = $stays->filter(fn ($stay) => $stay->check_in->lte($night) && $stay->check_out->gt($night))->pluck('room_id')
                ->merge($orders->filter(fn ($order) => $order->out_of_service_from->lte($night) && $order->out_of_service_through->gte($night))->pluck('room_id'))
                ->unique();

            return ['date' => $night->toDateString(), 'available' => $roomIds->diff($taken)->count()];
        })->all();
    }
}
