<?php

namespace App\Enums;

enum RoomReadiness: string
{
    case Clean = 'clean';
    case Dirty = 'dirty';
    case Cleaning = 'cleaning';
    case Inspected = 'inspected';
}
