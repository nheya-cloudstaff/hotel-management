<?php

namespace App\Models;

use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
    ];

    /**
     * The reservation with the latest check-in.
     *
     * @return HasOne<Reservation, $this>
     */
    public function lastStay(): HasOne
    {
        return $this->hasOne(Reservation::class)->ofMany(['check_in' => 'max', 'id' => 'max']);
    }

    /**
     * Guests whose name contains the term (case-insensitive; % and _ match literally).
     *
     * @param  Builder<self>  $query
     */
    public function scopeNameContains(Builder $query, string $term): void
    {
        $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
