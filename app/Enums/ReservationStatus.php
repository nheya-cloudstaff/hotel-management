<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * @return list<self>
     */
    public static function releasingRoom(): array
    {
        return [self::Cancelled, self::NoShow];
    }
}
