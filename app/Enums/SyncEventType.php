<?php

namespace App\Enums;

enum SyncEventType: string
{
    case Availability = 'availability.updated';
    case Rate = 'rate.updated';
    case ReservationCreated = 'reservation.created';
    case ReservationModified = 'reservation.modified';
    case ReservationCancelled = 'reservation.cancelled';

    /**
     * @return list<self>
     */
    public static function inbound(): array
    {
        return [self::ReservationCreated, self::ReservationModified, self::ReservationCancelled];
    }
}
