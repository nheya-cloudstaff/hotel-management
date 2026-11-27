<?php

namespace App\Models;

use Database\Factories\DailyReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Snapshot saved when the night audit closes a business date.
 */
class DailyReport extends Model
{
    /** @use HasFactory<DailyReportFactory> */
    use HasFactory;

    public const METRICS = ['physical_rooms', 'sellable_rooms', 'rooms_occupied', 'arrivals', 'departures', 'payments_taken'];

    protected $fillable = [
        'business_date',
        ...self::METRICS,
        'last_folio_entry_id',
        'closed_by',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'closed_at' => 'datetime',
            'physical_rooms' => 'integer',
            'sellable_rooms' => 'integer',
            'rooms_occupied' => 'integer',
            'arrivals' => 'integer',
            'departures' => 'integer',
            'payments_taken' => 'integer',
            'last_folio_entry_id' => 'integer',
        ];
    }
}
