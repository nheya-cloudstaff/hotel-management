<?php

namespace App\Enums;

enum Role: string
{
    case Manager = 'manager';
    case Receptionist = 'receptionist';
    case Housekeeper = 'housekeeper';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * What the role can open, for the staff access table.
     */
    public function accessDescription(): string
    {
        if ($this === self::Manager) {
            return 'All modules';
        }

        return implode(', ', array_map(
            // Receptionists can see housekeeping but not change readiness or assignments.
            fn (Module $module) => $this === self::Receptionist && $module === Module::Housekeeping
                ? "{$module->title()} (view only)"
                : $module->title(),
            $this->modules(),
        ));
    }

    /**
     * Every role with its label and what it can open, for the staff access table.
     *
     * @return list<array{value: string, label: string, access: string}>
     */
    public static function catalog(): array
    {
        return array_map(fn (self $role) => [
            'value' => $role->value,
            'label' => $role->label(),
            'access' => $role->accessDescription(),
        ], self::cases());
    }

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
