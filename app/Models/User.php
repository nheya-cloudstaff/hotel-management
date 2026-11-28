<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'role',
        'password',
        'deactivated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deactivated_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * Unassign the rooms this user cleans (when they stop being an active housekeeper).
     */
    public function releaseAssignedRooms(): void
    {
        Room::where('housekeeper_id', $this->id)->update(['housekeeper_id' => null]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /**
     * Active housekeepers a manager can assign rooms to, by name.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function assignableHousekeepers(): array
    {
        return self::active()->where('role', Role::Housekeeper)->orderBy('name')->get(['id', 'name'])
            ->map(fn (self $user) => ['id' => $user->id, 'name' => $user->name])->all();
    }

    /**
     * Lock the target and every active manager, in id order, and return the locked target. A fixed lock order
     * means concurrent staff changes queue up instead of deadlocking. Call inside a transaction, and make every
     * decision from the returned row rather than a copy loaded earlier.
     */
    public static function lockForStaffChange(self $target): self
    {
        $locked = self::whereKey($target->id)
            ->orWhere(fn (Builder $query) => $query->whereNull('deactivated_at')->where('role', Role::Manager))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return $locked->firstWhere('id', $target->id) ?? throw (new ModelNotFoundException)->setModel(self::class, [$target->id]);
    }

    /**
     * Fail if taking $current (locked via lockForStaffChange) out of the manager role, with a new non-manager
     * role or null for deactivating, would leave no active manager.
     */
    public static function ensureManagerRemains(self $current, ?Role $newRole): void
    {
        if ($current->role !== Role::Manager || $newRole === Role::Manager) {
            return;
        }

        if (self::active()->where('role', Role::Manager)->whereKeyNot($current->id)->doesntExist()) {
            throw ValidationException::withMessages(['staff' => 'At least one active manager must remain.']);
        }
    }
}
