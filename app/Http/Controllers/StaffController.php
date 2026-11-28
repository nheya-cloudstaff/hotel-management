<?php

namespace App\Http\Controllers;

use App\Actions\Staff\AddStaffMember;
use App\Actions\Staff\ChangeStaffRole;
use App\Actions\Staff\DeactivateStaffMember;
use App\Actions\Staff\ReactivateStaffMember;
use App\Enums\Role;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffRoleRequest;
use App\Http\Resources\StaffResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('staff', [
            'staff' => StaffResource::collection(User::orderBy('name')->get())->resolve(),
            'roles' => Role::catalog(),
        ]);
    }

    public function store(StoreStaffRequest $request, AddStaffMember $addStaff): RedirectResponse
    {
        $addStaff->handle($request->user(), $request->validated());

        return back();
    }

    public function updateRole(UpdateStaffRoleRequest $request, ChangeStaffRole $changeRole, User $user): RedirectResponse
    {
        $changeRole->handle($request->user(), $user, $request->role());

        return back();
    }

    public function deactivate(Request $request, DeactivateStaffMember $deactivate, User $user): RedirectResponse
    {
        $deactivate->handle($request->user(), $user);

        return back();
    }

    public function reactivate(Request $request, ReactivateStaffMember $reactivate, User $user): RedirectResponse
    {
        $reactivate->handle($request->user(), $user);

        return back();
    }
}
