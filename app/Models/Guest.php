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
     * Guests by name, optionally narrowed by a search term, each with their latest stay.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDirectory(Builder $query, string $search): void
    {
        $query->with('lastStay.room')
            ->when($search !== '', fn (Builder $query) => $query->nameContains($search))
            ->orderBy('name');
    }

    public function loadStayHistory(): self
    {
        return $this->load(['reservations' => fn ($query) => $query->with('room')->orderByDesc('check_in')->orderByDesc('id')]);
    }

    /**
     * Find the guest by name or create them, inside a transaction. The locking read sees rows other transactions
     * committed (firstOrCreate's plain read would not), and two concurrent creators of the same new name deadlock
     * on the gap lock instead of hitting the unique index, so the transaction retry finds the committed guest.
     */
    public static function findOrCreateByName(string $name): self
    {
        return self::where('name', $name)->lockForUpdate()->first() ?? self::create(['name' => $name]);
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
