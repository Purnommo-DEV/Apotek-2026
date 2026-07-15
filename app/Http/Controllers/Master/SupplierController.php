<?php

namespace App\Http\Controllers\Master;

use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Services\Foundation\PolicyEngine;
use App\Services\Master\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class SupplierController extends Controller
{
    public function index(PolicyEngine $policyEngine): View
    {
        Gate::authorize('viewAny', Supplier::class);

        return view('master.suppliers.index', [
            'statuses' => SupplierStatus::cases(),
            'defaultSupplierIsPkp' => $policyEngine->defaultSupplierIsPkp(),
        ]);
    }

    public function datatable(Request $request, SupplierService $supplierService): JsonResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        return DataTables::eloquent($supplierService->query(
            $request->string('status')->toString(),
            $request->string('city')->toString()
        ))
            ->addColumn('status_label', fn (Supplier $supplier): string => $supplier->status->label())
            ->addColumn('payment_term_label', fn (Supplier $supplier): string => $supplier->payment_term_days === 0
                ? 'COD'
                : "{$supplier->payment_term_days} hari")
            ->addColumn('full_address', fn (Supplier $supplier): string => collect([
                $supplier->address,
                $supplier->city,
                $supplier->province,
                $supplier->postal_code,
            ])->filter()->implode(', ') ?: '-')
            ->addColumn('can_edit', fn (Supplier $supplier): bool => $request->user()->can('update', $supplier))
            ->addColumn('can_delete', fn (Supplier $supplier): bool => $request->user()->can('delete', $supplier))
            ->toJson();
    }

    public function store(StoreSupplierRequest $request, SupplierService $supplierService): JsonResponse
    {
        $supplier = $supplierService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Supplier berhasil ditambahkan.',
            'data' => $this->payload($supplier),
        ], 201);
    }

    public function show(Supplier $supplier): JsonResponse
    {
        Gate::authorize('view', $supplier);

        return response()->json([
            'data' => $this->payload($supplier),
        ]);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier, SupplierService $supplierService): JsonResponse
    {
        $supplier = $supplierService->update($supplier, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Supplier berhasil diperbarui.',
            'data' => $this->payload($supplier),
        ]);
    }

    public function destroy(Supplier $supplier, SupplierService $supplierService): JsonResponse
    {
        Gate::authorize('delete', $supplier);

        $supplierService->delete($supplier, request()->user());

        return response()->json([
            'message' => 'Supplier berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'code' => $supplier->code,
            'name' => $supplier->name,
            'pic_name' => $supplier->pic_name,
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'address' => $supplier->address,
            'city' => $supplier->city,
            'province' => $supplier->province,
            'postal_code' => $supplier->postal_code,
            'tax_number' => $supplier->tax_number,
            'is_pkp' => (bool) $supplier->is_pkp,
            'is_pkp_label' => $supplier->is_pkp ? 'PKP' : 'Non PKP',
            'default_tax_mode' => $supplier->default_tax_mode,
            'default_tax_mode_label' => $this->taxModeLabel($supplier->default_tax_mode),
            'supports_expired_return' => (bool) $supplier->supports_expired_return,
            'supports_expired_return_label' => $supplier->supports_expired_return ? 'Mendukung Retur ED' : 'Retur ED Tidak Tersedia',
            'return_expired_allowed' => (bool) $supplier->return_expired_allowed,
            'return_expired_allowed_label' => $supplier->return_expired_allowed ? 'Return Expired Allowed' : 'Return Expired Tidak Diizinkan',
            'minimal_remaining_ed_days' => (int) ($supplier->minimal_remaining_ed_days ?? 0),
            'return_window_days' => (int) ($supplier->return_window_days ?? 0),
            'maximum_return_days' => (int) ($supplier->maximum_return_days ?? 0),
            'required_return_documents' => $supplier->required_return_documents ?? [],
            'required_return_documents_label' => collect($supplier->required_return_documents ?? [])->filter()->implode(', ') ?: '-',
            'special_return_note' => $supplier->special_return_note,
            'payment_term_days' => $supplier->payment_term_days,
            'status' => $supplier->status->value,
            'status_label' => $supplier->status->label(),
            'notes' => $supplier->notes,
        ];
    }

    private function taxModeLabel(?string $mode): string
    {
        return match ($mode) {
            'include' => 'Include Tax',
            'exclude' => 'Exclude Tax',
            'none' => 'Tanpa Pajak',
            default => 'Default System',
        };
    }
}
