<?php

namespace App\Enums;

enum ReservationAction: string
{
    case CheckIn = 'check_in';
    case Edit = 'edit';
    case Cancel = 'cancel';
    case CheckOut = 'check_out';

    public function requiredStatus(): ReservationStatus
    {
        return $this === self::CheckOut ? ReservationStatus::CheckedIn : ReservationStatus::Confirmed;
    }

    public function rejection(): string
    {
        return match ($this) {
            self::CheckIn => 'Only confirmed reservations can be checked in.',
            self::Edit => 'Only confirmed reservations can be edited.',
            self::Cancel => 'Only reservations that have not checked in can be cancelled.',
            self::CheckOut => 'Only checked-in reservations can be checked out.',
        };
    }
}
