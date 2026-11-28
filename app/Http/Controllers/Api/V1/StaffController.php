<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Staff\AddStaffMember;
use App\Actions\Staff\ChangeStaffRole;
use App\Actions\Staff\DeactivateStaffMember;
use App\Actions\Staff\ReactivateStaffMember;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffRoleRequest;
use App\Http\Resources\StaffResource;
use App\Models\User;
use App\Services\ActivityFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffController extends Controller
{
    /**
     * Staff accounts by name, plus `roles`: what each role can open.
     */
    public function index(): AnonymousResourceCollection
    {
        return StaffResource::collection(User::orderBy('name')->get())->additional(['roles' => Role::catalog()]);
    }

    /**
     * Add a staff member with an initial password.
     */
    public function store(StoreStaffRequest $request, AddStaffMember $addStaff): JsonResponse
    {
        return (new StaffResource($addStaff->handle($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    /**
     * Change another staff member's role. At least one active manager must remain.
     */
    public function updateRole(UpdateStaffRoleRequest $request, ChangeStaffRole $changeRole, User $user): StaffResource
    {
        return new StaffResource($changeRole->handle($request->user(), $user, $request->role()));
    }

    /**
     * Deactivate another staff member. Their API tokens are revoked and their rooms unassigned.
     */
    public function deactivate(Request $request, DeactivateStaffMember $deactivate, User $user): StaffResource
    {
        return new StaffResource($deactivate->handle($request->user(), $user));
    }

    /**
     * Let a deactivated staff member sign in again.
     */
    public function reactivate(Request $request, ReactivateStaffMember $reactivate, User $user): StaffResource
    {
        return new StaffResource($reactivate->handle($request->user(), $user));
    }

    /**
     * The activity log, newest first, 50 per page. Optional `date` (Y-m-d, the property's day) and `user` (staff id)
     * filters; invalid values are ignored. `filters` echoes what was applied.
     */
    public function activity(Request $request, ActivityFeed $feed): AnonymousResourceCollection
    {
        $filters = $feed->filters($request->query('date'), $request->query('user'));

        return JsonResource::collection($feed->entries($filters))->additional(['filters' => $filters]);
    }
}
