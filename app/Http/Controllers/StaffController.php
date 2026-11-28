<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreStaffRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('staff', [
            'staff' => User::orderBy('name')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'active' => $user->isActive(),
                'is_self' => $user->is($request->user()),
            ]),
            'roles' => array_map(fn (Role $role) => [
                'value' => $role->value,
                'label' => $role->label(),
                'access' => $role->accessDescription(),
            ], Role::cases()),
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        try {
            $user = User::create($request->validated());
        } catch (UniqueConstraintViolationException) {
            // Another request added the same email between validation and the insert.
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }

        $this->log($request, "added {$user->name} as {$user->role->value}.");

        return back();
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $role = Role::from($request->validate(['role' => ['required', Rule::enum(Role::class)]])['role']);
        $this->ensureNotSelf($request, $user, 'You cannot change your own role.');

        $previous = DB::transaction(function () use ($user, $role) {
            $current = User::lockForStaffChange($user);
            User::ensureManagerRemains($current, $role);

            $previous = $current->role;
            $current->update(['role' => $role]);

            if ($role !== Role::Housekeeper) {
                $current->releaseAssignedRooms();
            }

            return $previous;
        }, ReservationGuard::ATTEMPTS);

        if ($previous !== $role) {
            $this->log($request, "changed {$user->name}'s role from {$previous->value} to {$role->value}.");
        }

        return back();
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotSelf($request, $user, 'You cannot deactivate your own account.');

        $changed = DB::transaction(function () use ($user) {
            $current = User::lockForStaffChange($user);

            if (! $current->isActive()) {
                return false;
            }

            User::ensureManagerRemains($current, null);
            $current->update(['deactivated_at' => now()]);
            $current->releaseAssignedRooms();
            $current->tokens()->delete();

            return true;
        }, ReservationGuard::ATTEMPTS);

        if ($changed) {
            $this->log($request, "deactivated {$user->name}.");
        }

        return back();
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        $changed = DB::transaction(function () use ($user) {
            $current = User::lockForStaffChange($user);

            if ($current->isActive()) {
                return false;
            }

            $current->update(['deactivated_at' => null]);

            return true;
        }, ReservationGuard::ATTEMPTS);

        if ($changed) {
            $this->log($request, "reactivated {$user->name}.");
        }

        return back();
    }

    private function log(Request $request, string $action): void
    {
        ActivityLog::record($request->user(), "{$request->user()->name} {$action}");
    }

    private function ensureNotSelf(Request $request, User $user, string $message): void
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['staff' => $message]);
        }
    }
}
