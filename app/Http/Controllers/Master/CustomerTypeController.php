<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerType\StoreCustomerTypeRequest;
use App\Http\Requests\CustomerType\UpdateCustomerTypeRequest;
use App\Models\CustomerType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class CustomerTypeController extends Controller
{
    public function index(): View
    {
        Gate::authorize('permission', 'settings.view');

        return view('master.customer-types.index');
    }

    public function datatable(Request $request): JsonResponse
    {
        Gate::authorize('permission', 'settings.view');

        return DataTables::eloquent(
            CustomerType::query()
                ->withCount('productPrices')
                ->when($request->string('active')->toString() === 'active', fn ($query) => $query->where('is_active', true))
                ->when($request->string('active')->toString() === 'inactive', fn ($query) => $query->where('is_active', false))
                ->orderByDesc('is_default')
                ->orderBy('name')
        )
            ->addColumn('discount_label', fn (CustomerType $type): string => percentage($type->default_discount_percent, 2))
            ->addColumn('default_label', fn (CustomerType $type): string => $type->is_default ? 'Default' : '-')
            ->addColumn('active_label', fn (CustomerType $type): string => $type->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('can_edit', fn (CustomerType $type): bool => $request->user()?->hasPermission('settings.edit') ?? false)
            ->addColumn('can_delete', fn (CustomerType $type): bool => ($request->user()?->hasPermission('settings.delete') ?? false) && ! $type->is_default)
            ->toJson();
    }

    public function store(StoreCustomerTypeRequest $request): JsonResponse
    {
        $type = DB::transaction(function () use ($request): CustomerType {
            $data = $request->validated();

            if ($data['is_default'] ?? false) {
                CustomerType::query()->update(['is_default' => false]);
            }

            return CustomerType::query()->create($data);
        });

        return response()->json([
            'message' => 'Customer Type berhasil ditambahkan.',
            'data' => $this->payload($type),
        ], 201);
    }

    public function show(CustomerType $customerType): JsonResponse
    {
        Gate::authorize('permission', 'settings.view');

        return response()->json([
            'data' => $this->payload($customerType),
        ]);
    }

    public function update(UpdateCustomerTypeRequest $request, CustomerType $customerType): JsonResponse
    {
        $type = DB::transaction(function () use ($request, $customerType): CustomerType {
            $data = $request->validated();

            if ($data['is_default'] ?? false) {
                CustomerType::query()
                    ->whereKeyNot($customerType->id)
                    ->update(['is_default' => false]);
            }

            $customerType->fill($data)->save();

            return $customerType->refresh();
        });

        return response()->json([
            'message' => 'Customer Type berhasil diperbarui.',
            'data' => $this->payload($type),
        ]);
    }

    public function destroy(CustomerType $customerType): JsonResponse
    {
        Gate::authorize('permission', 'settings.delete');

        if ($customerType->is_default) {
            return response()->json([
                'message' => 'Customer Type default tidak dapat dihapus.',
            ], 422);
        }

        $customerType->delete();

        return response()->json([
            'message' => 'Customer Type berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CustomerType $type): array
    {
        return [
            'id' => $type->id,
            'code' => $type->code,
            'name' => $type->name,
            'default_discount_percent' => $type->default_discount_percent,
            'is_default' => $type->is_default,
            'is_active' => $type->is_active,
            'notes' => $type->notes,
        ];
    }
}
