<?php

namespace App\Models;

use App\Enums\FolioEntryType;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolioEntry extends Model
{
    protected $fillable = [
        'type',
        'description',
        'amount',
        'method',
        'reference',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => FolioEntryType::class,
            'amount' => 'integer',
            'method' => PaymentMethod::class,
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
