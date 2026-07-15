<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Models\Branch;
use App\Models\BranchOperatingHour;
use App\Models\User;
use App\Services\Master\BranchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class BranchController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Branch::class);

        return view('master.branches.index', [
            'statuses' => BranchStatus::cases(),
            'users' => User::query()->accessibleTo(request()->user())
                ->where('status', UserStatus::Active)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'days' => $this->days(),
        ]);
    }

    public function datatable(Request $request, BranchService $branchService): JsonResponse
    {
        Gate::authorize('viewAny', Branch::class);

        return DataTables::eloquent($branchService->query(
            $request->string('status')->toString(),
            $request->string('city')->toString(),
            $request->user()
        ))
            ->addColumn('status_label', fn (Branch $branch): string => $branch->status->label())
            ->addColumn('users_count', fn (Branch $branch): int => (int) $branch->users_count)
            ->addColumn('full_address', fn (Branch $branch): string => collect([
                $branch->address,
                $branch->city,
                $branch->province,
                $branch->postal_code,
            ])->filter()->implode(', ') ?: '-')
            ->addColumn('can_edit', fn (Branch $branch): bool => $request->user()->can('update', $branch))
            ->addColumn('can_delete', fn (Branch $branch): bool => $request->user()->can('delete', $branch))
            ->toJson();
    }

    public function store(StoreBranchRequest $request, BranchService $branchService): JsonResponse
    {
        $branch = $branchService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Cabang berhasil ditambahkan.',
            'data' => $this->payload($branch),
        ], 201);
    }

    public function show(Branch $branch): JsonResponse
    {
        Gate::authorize('view', $branch);

        return response()->json([
            'data' => $this->payload($branch->load(['operatingHours', 'users'])),
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch, BranchService $branchService): JsonResponse
    {
        $branch = $branchService->update($branch, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Cabang berhasil diperbarui.',
            'data' => $this->payload($branch),
        ]);
    }

    public function destroy(Request $request, Branch $branch, BranchService $branchService): JsonResponse
    {
        Gate::authorize('delete', $branch);

        $branchService->delete($branch, $request->user());

        return response()->json([
            'message' => 'Cabang berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Branch $branch): array
    {
        $primaryUser = $branch->users->first(fn (User $user): bool => (bool) $user->pivot->is_primary);

        return [
            'id' => $branch->id,
            'code' => $branch->code,
            'name' => $branch->name,
            'phone' => $branch->phone,
            'address' => $branch->address,
            'city' => $branch->city,
            'province' => $branch->province,
            'postal_code' => $branch->postal_code,
            'status' => $branch->status->value,
            'status_label' => $branch->status->label(),
            'user_ids' => $branch->users->pluck('id')->values()->all(),
            'primary_user_id' => $primaryUser?->id,
            'users' => $branch->users
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_primary' => (bool) $user->pivot->is_primary,
                    'status' => $user->pivot->status,
                ])
                ->values()
                ->all(),
            'operating_hours' => $branch->operatingHours
                ->sortBy('day_of_week')
                ->map(fn (BranchOperatingHour $hour): array => [
                    'day_of_week' => $hour->day_of_week,
                    'day_label' => $this->days()[$hour->day_of_week],
                    'open_time' => $hour->open_time ? substr((string) $hour->open_time, 0, 5) : null,
                    'close_time' => $hour->close_time ? substr((string) $hour->close_time, 0, 5) : null,
                    'is_closed' => $hour->is_closed,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function days(): array
    {
        return [
            0 => 'Minggu',
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];
    }
}
