<?php

namespace App\Enums;

enum Module: string
{
    case Overview = 'overview';
    case Reservations = 'reservations';
    case RoomsRates = 'rooms-rates';
    case Housekeeping = 'housekeeping';
    case Maintenance = 'maintenance';
    case Guests = 'guests';
    case Cashiering = 'cashiering';
    case NightAudit = 'night-audit';
    case Reports = 'reports';
    case ChannelManager = 'channel-manager';
    case Staff = 'staff';
    case PropertySettings = 'property-settings';

    public function title(): string
    {
        return match ($this) {
            self::Overview => 'Overview',
            self::Reservations => 'Reservations',
            self::RoomsRates => 'Rooms & rates',
            self::Housekeeping => 'Housekeeping',
            self::Maintenance => 'Maintenance',
            self::Guests => 'Guests',
            self::Cashiering => 'Cashiering',
            self::NightAudit => 'Night audit',
            self::Reports => 'Reports',
            self::ChannelManager => 'Channel manager',
            self::Staff => 'Staff & activity',
            self::PropertySettings => 'Settings',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Cashiering, self::NightAudit, self::Reports => 'Finance',
            self::ChannelManager, self::Staff, self::PropertySettings => 'Property',
            default => 'Operations',
        };
    }

    public function url(): string
    {
        return '/'.$this->value;
    }

    /**
     * @return list<array{title: string, items: list<array{key: string, title: string, url: string}>}>
     */
    public static function navigationFor(Role $role): array
    {
        $groups = [];

        foreach (self::cases() as $module) {
            if (! $role->canAccess($module)) {
                continue;
            }

            $groups[$module->group()][] = [
                'key' => $module->value,
                'title' => $module->title(),
                'url' => $module->url(),
            ];
        }

        return array_map(
            fn (string $title, array $items) => ['title' => $title, 'items' => $items],
            array_keys($groups),
            array_values($groups),
        );
    }
}
