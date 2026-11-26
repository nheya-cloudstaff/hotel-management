<?php

namespace App\Enums;

enum BookingSource: string
{
    case Direct = 'direct';
    case WalkIn = 'walk_in';
    case Suitescape = 'suitescape';
}
