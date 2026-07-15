<?php

namespace App\Http\Controllers\Master;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\ResetUserPasswordRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\Branch;
use App\Models\LoginHistory;
use App\Models\Role;
use App\Models\User;
use App\Services\Master\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class UserController extends Controller
{
    public function index(Request $request, UserService $userService): View
    {
        Gate::authorize('viewAny', User::class);

        return view('master.users.index', [
            'statuses' => UserStatus::cases(),
            'roles' => $userService->assignableRoles($request->user()),
            'branches' => $request->user()->accessibleBranches(),
        ]);
    }

    public function datatable(Request $request, UserService $userService): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return DataTables::eloquent($userService->query(
            $request->user(),
            $request->string('status')->toString(),
            $request->string('role_id')->toString(),
            $request->string('branch_id')->toString()
        ))
            ->addColumn('status_label', fn (User $user): string => $user->status->label())
            ->addColumn('status_value', fn (User $user): string => $user->status->value)
            ->addColumn('role_names', fn (User $user): string => $user->roles->pluck('display_name')->implode(', ') ?: '-')
            ->addColumn('branch_names', fn (User $user): string => $user->branches->pluck('name')->implode(', ') ?: '-')
            ->addColumn('can_edit', fn (User $user): bool => $request->user()->can('update', $user))
            ->addColumn('can_delete', fn (User $user): bool => $request->user()->can('delete', $user))
            ->addColumn('can_reset_password', fn (User $user): bool => $request->user()->can('resetPassword', $user))
            ->addColumn('can_set_status', fn (User $user): bool => $request->user()->can('setStatus', $user))
            ->toJson();
    }

    public function store(StoreUserRequest $request, UserService $userService): JsonResponse
    {
        $user = $userService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'User berhasil ditambahkan.',
            'data' => $this->payload($user),
        ], 201);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return response()->json([
            'data' => $this->payload($user->load(['roles', 'branches'])),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UserService $userService): JsonResponse
    {
        $user = $userService->update($user, $request->validated(), $request->user());

        return response()->json([
            'message' => 'User berhasil diperbarui.',
            'data' => $this->payload($user),
        ]);
    }

    public function destroy(Request $request, User $user, UserService $userService): JsonResponse
    {
        Gate::authorize('delete', $user);

        $userService->delete($user, $request->user());

        return response()->json([
            'message' => 'User berhasil dihapus.',
        ]);
    }

    public function resetPassword(
        ResetUserPasswordRequest $request,
        User $user,
        UserService $userService
    ): JsonResponse {
        $userService->resetPassword($user, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Password user berhasil direset.',
        ]);
    }

    public function activate(Request $request, User $user, UserService $userService): JsonResponse
    {
        Gate::authorize('setStatus', $user);

        $userService->setStatus($user, UserStatus::Active, $request->user());

        return response()->json([
            'message' => 'User berhasil diaktifkan.',
        ]);
    }

    public function deactivate(Request $request, User $user, UserService $userService): JsonResponse
    {
        Gate::authorize('setStatus', $user);

        $userService->setStatus($user, UserStatus::Inactive, $request->user());

        return response()->json([
            'message' => 'User berhasil dinonaktifkan.',
        ]);
    }

    public function loginHistories(User $user, UserService $userService): JsonResponse
    {
        Gate::authorize('view', $user);

        return DataTables::eloquent($userService->loginHistoryQuery($user))
            ->addColumn('logged_in_at_label', fn (LoginHistory $history): string => $history->logged_in_at?->format('d/m/Y H:i') ?? '-')
            ->addColumn('logged_out_at_label', fn (LoginHistory $history): string => $history->logged_out_at?->format('d/m/Y H:i') ?? '-')
            ->toJson();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        $primaryBranch = $user->branches->first(fn (Branch $branch): bool => (bool) $branch->pivot->is_primary);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status->value,
            'status_label' => $user->status->label(),
            'force_password_change' => $user->force_password_change,
            'last_login_at' => $user->last_login_at?->format('d/m/Y H:i'),
            'role_ids' => $user->roles->pluck('id')->values()->all(),
            'branch_ids' => $user->branches->pluck('id')->values()->all(),
            'primary_branch_id' => $primaryBranch?->id,
            'roles' => $user->roles
                ->map(fn (Role $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'display_name' => $role->display_name,
                ])
                ->values()
                ->all(),
            'branches' => $user->branches
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'is_primary' => (bool) $branch->pivot->is_primary,
                    'status' => $branch->pivot->status,
                ])
                ->values()
                ->all(),
        ];
    }
}
