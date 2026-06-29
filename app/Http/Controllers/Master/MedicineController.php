<?php

namespace App\Http\Controllers\Master;

use App\Enums\MedicineStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medicine\StoreMedicineRequest;
use App\Http\Requests\Medicine\UpdateMedicineRequest;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Services\Master\MedicineService;
use App\Services\Master\MedicineSupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class MedicineController extends Controller
{
    public function index(MedicineSupportService $medicineSupportService): View
    {
        Gate::authorize('viewAny', Medicine::class);

        return view('master.medicines.index', [
            'statuses' => MedicineStatus::cases(),
            'supportDefinitions' => $medicineSupportService->definitions(),
            'categories' => $this->activeOptions(MedicineCategory::class),
            'groups' => $this->activeOptions(MedicineGroup::class),
            'dosageForms' => $this->activeOptions(DosageForm::class),
            'units' => $this->activeOptions(MedicineUnit::class),
            'manufacturers' => $this->activeOptions(MedicineManufacturer::class),
        ]);
    }

    public function datatable(Request $request, MedicineService $medicineService): JsonResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        return DataTables::eloquent($medicineService->query(
            $request->string('status')->toString(),
            $request->string('category_id')->toString(),
            $request->string('group_id')->toString()
        ))
            ->addColumn('status_label', fn (Medicine $medicine): string => $medicine->status->label())
            ->addColumn('category_name', fn (Medicine $medicine): string => $medicine->category?->name ?? '-')
            ->addColumn('group_name', fn (Medicine $medicine): string => $medicine->group?->name ?? '-')
            ->addColumn('dosage_form_name', fn (Medicine $medicine): string => $medicine->dosageForm?->name ?? '-')
            ->addColumn('unit_name', fn (Medicine $medicine): string => $medicine->unit?->name ?? '-')
            ->addColumn('manufacturer_name', fn (Medicine $medicine): string => $medicine->manufacturer?->name ?? '-')
            ->addColumn('purchase_price_label', fn (Medicine $medicine): string => number_format((float) $medicine->purchase_price, 0, ',', '.'))
            ->addColumn('selling_price_label', fn (Medicine $medicine): string => number_format((float) $medicine->selling_price, 0, ',', '.'))
            ->addColumn('requires_prescription', fn (Medicine $medicine): bool => (bool) $medicine->group?->requires_prescription)
            ->addColumn('can_edit', fn (Medicine $medicine): bool => $request->user()->can('update', $medicine))
            ->addColumn('can_delete', fn (Medicine $medicine): bool => $request->user()->can('delete', $medicine))
            ->toJson();
    }

    public function store(StoreMedicineRequest $request, MedicineService $medicineService): JsonResponse
    {
        $medicine = $medicineService->create($request->validated());

        return response()->json([
            'message' => 'Obat berhasil ditambahkan.',
            'data' => $this->payload($medicine),
        ], 201);
    }

    public function show(Medicine $medicine): JsonResponse
    {
        Gate::authorize('view', $medicine);

        return response()->json([
            'data' => $this->payload($medicine->load(['category', 'group', 'dosageForm', 'unit', 'manufacturer'])),
        ]);
    }

    public function update(UpdateMedicineRequest $request, Medicine $medicine, MedicineService $medicineService): JsonResponse
    {
        $medicine = $medicineService->update($medicine, $request->validated());

        return response()->json([
            'message' => 'Obat berhasil diperbarui.',
            'data' => $this->payload($medicine),
        ]);
    }

    public function destroy(Medicine $medicine, MedicineService $medicineService): JsonResponse
    {
        Gate::authorize('delete', $medicine);

        $medicineService->delete($medicine);

        return response()->json([
            'message' => 'Obat berhasil dihapus.',
        ]);
    }

    /**
     * @param  class-string  $model
     */
    private function activeOptions(string $model)
    {
        return $model::query()
            ->where('status', MedicineStatus::Active)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Medicine $medicine): array
    {
        return [
            'id' => $medicine->id,
            'barcode' => $medicine->barcode,
            'name' => $medicine->name,
            'generic_name' => $medicine->generic_name,
            'medicine_category_id' => $medicine->medicine_category_id,
            'medicine_group_id' => $medicine->medicine_group_id,
            'dosage_form_id' => $medicine->dosage_form_id,
            'medicine_unit_id' => $medicine->medicine_unit_id,
            'medicine_manufacturer_id' => $medicine->medicine_manufacturer_id,
            'purchase_price' => $medicine->purchase_price,
            'selling_price' => $medicine->selling_price,
            'margin_percent' => $medicine->margin_percent,
            'tax_percent' => $medicine->tax_percent,
            'rack' => $medicine->rack,
            'minimum_stock' => $medicine->minimum_stock,
            'status' => $medicine->status->value,
            'status_label' => $medicine->status->label(),
            'notes' => $medicine->notes,
            'category' => $medicine->category?->name,
            'group' => $medicine->group?->name,
            'group_requires_prescription' => (bool) $medicine->group?->requires_prescription,
            'dosage_form' => $medicine->dosageForm?->name,
            'unit' => $medicine->unit?->name,
            'manufacturer' => $medicine->manufacturer?->name,
        ];
    }
}
