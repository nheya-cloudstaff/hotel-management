<?php

namespace App\Enums;

enum InventoryStatus: string
{
    case Sellable = 'sellable';
    case OutOfService = 'out_of_service';
}
