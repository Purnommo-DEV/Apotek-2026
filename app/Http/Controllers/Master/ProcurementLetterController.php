<?php

namespace App\Http\Controllers\Master;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProcurementLetter\StoreProcurementLetterRequest;
use App\Http\Requests\ProcurementLetter\UpdateProcurementLetterRequest;
use App\Models\ProcurementLetter;
use App\Models\ProcurementLetterProductType;
use App\Services\Master\ProcurementLetterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ProcurementLetterController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ProcurementLetter::class);

        return view('master.procurement-letters.index', [
            'productTypes' => ProductType::cases(),
            'resetPeriods' => [
                'daily' => 'Harian',
                'monthly' => 'Bulanan',
                'yearly' => 'Tahunan',
                'never' => 'Tidak Reset',
            ],
        ]);
    }

    public function datatable(Request $request, ProcurementLetterService $service): JsonResponse
    {
        Gate::authorize('viewAny', ProcurementLetter::class);

        return DataTables::eloquent($service->query(
            $request->string('active')->toString(),
            $request->string('category')->toString()
        ))
            ->addColumn('active_label', fn (ProcurementLetter $letter): string => $letter->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('product_types_label', fn (ProcurementLetter $letter): string => $this->productTypesLabel($letter))
            ->addColumn('default_types_label', fn (ProcurementLetter $letter): string => $this->defaultTypesLabel($letter))
            ->addColumn('numbering_label', fn (ProcurementLetter $letter): string => $letter->number_prefix.' / '.$letter->number_format)
            ->addColumn('can_edit', fn (ProcurementLetter $letter): bool => $request->user()?->can('update', $letter) ?? false)
            ->addColumn('can_delete', fn (ProcurementLetter $letter): bool => ($request->user()?->can('delete', $letter) ?? false) && $letter->purchases_count === 0)
            ->toJson();
    }

    public function store(StoreProcurementLetterRequest $request, ProcurementLetterService $service): JsonResponse
    {
        $letter = $service->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Procurement Letter berhasil ditambahkan.',
            'data' => $this->payload($letter),
        ], 201);
    }

    public function show(ProcurementLetter $procurementLetter): JsonResponse
    {
        Gate::authorize('view', $procurementLetter);

        return response()->json([
            'data' => $this->payload($procurementLetter->load('productTypes')),
        ]);
    }

    public function update(UpdateProcurementLetterRequest $request, ProcurementLetter $procurementLetter, ProcurementLetterService $service): JsonResponse
    {
        $letter = $service->update($procurementLetter, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Procurement Letter berhasil diperbarui.',
            'data' => $this->payload($letter),
        ]);
    }

    public function destroy(ProcurementLetter $procurementLetter, ProcurementLetterService $service): JsonResponse
    {
        Gate::authorize('delete', $procurementLetter);

        $service->delete($procurementLetter, request()->user());

        return response()->json([
            'message' => 'Procurement Letter berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ProcurementLetter $letter): array
    {
        $letter->loadMissing('productTypes');

        return [
            'id' => $letter->id,
            'code' => $letter->code,
            'name' => $letter->name,
            'letter_category' => $letter->letter_category,
            'description' => $letter->description,
            'is_active' => (bool) $letter->is_active,
            'template_document' => $letter->template_document,
            'document_number_type' => $letter->document_number_type,
            'number_prefix' => $letter->number_prefix,
            'number_format' => $letter->number_format,
            'number_reset_period' => $letter->number_reset_period,
            'number_length' => $letter->number_length,
            'date_format' => $letter->date_format,
            'product_types' => $letter->productTypes->pluck('product_type')->values()->all(),
            'default_product_types' => $letter->productTypes
                ->filter(fn (ProcurementLetterProductType $row): bool => $row->is_default)
                ->pluck('product_type')
                ->values()
                ->all(),
            'notes' => $letter->notes,
        ];
    }

    private function productTypesLabel(ProcurementLetter $letter): string
    {
        return $letter->productTypes
            ->map(fn (ProcurementLetterProductType $row): string => $this->productTypeLabel($row->product_type))
            ->implode(', ') ?: '-';
    }

    private function defaultTypesLabel(ProcurementLetter $letter): string
    {
        return $letter->productTypes
            ->filter(fn (ProcurementLetterProductType $row): bool => $row->is_default)
            ->map(fn (ProcurementLetterProductType $row): string => $this->productTypeLabel($row->product_type))
            ->implode(', ') ?: '-';
    }

    private function productTypeLabel(string $value): string
    {
        return ProductType::tryFrom($value)?->label() ?? str($value)->headline()->toString();
    }
}
