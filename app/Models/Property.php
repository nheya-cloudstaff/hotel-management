<?php

namespace App\Models;

use App\Models\Concerns\IsSingleRow;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory, IsSingleRow;

    public const DEFAULTS = [
        'name' => 'Harborlight Hotel',
        'location' => 'Angeles City, Pampanga',
        'timezone' => 'Asia/Manila',
        'currency' => 'PHP',
        'check_in_time' => '14:00',
        'checkout_time' => '12:00',
        'notify_new_bookings' => true,
        'notify_housekeeping_updates' => true,
        'notify_sync_exceptions' => true,
    ];

    protected $fillable = [
        'name',
        'location',
        'timezone',
        'currency',
        'check_in_time',
        'checkout_time',
        'notify_new_bookings',
        'notify_housekeeping_updates',
        'notify_sync_exceptions',
        'business_date',
    ];

    protected function casts(): array
    {
        return [
            'notify_new_bookings' => 'boolean',
            'notify_housekeeping_updates' => 'boolean',
            'notify_sync_exceptions' => 'boolean',
            'business_date' => 'date',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function newRowAttributes(): array
    {
        return [...self::DEFAULTS, 'business_date' => now(self::DEFAULTS['timezone'])->toDateString()];
    }
}
