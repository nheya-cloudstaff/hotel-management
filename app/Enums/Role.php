<?php

namespace App\Enums;

enum Role: string
{
    case Manager = 'manager';
    case Receptionist = 'receptionist';
    case Housekeeper = 'housekeeper';

    /**
     * @return list<Module>
     */
    public function modules(): array
    {
        return match ($this) {
            self::Manager => Module::cases(),
            self::Receptionist => [
                Module::Overview,
                Module::Reservations,
                Module::Housekeeping,
                Module::Guests,
                Module::Cashiering,
            ],
            self::Housekeeper => [Module::Housekeeping],
        };
    }

    public function canAccess(Module $module): bool
    {
        return in_array($module, $this->modules(), true);
    }
}
