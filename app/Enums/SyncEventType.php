<?php

namespace App\Enums;

enum SyncEventType: string
{
    case Availability = 'availability.updated';
    case Rate = 'rate.updated';
}
