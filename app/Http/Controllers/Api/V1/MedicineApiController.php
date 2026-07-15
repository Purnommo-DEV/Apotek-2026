<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MedicineStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MedicineResource;
use App\Models\Medicine;
use App\Support\Api\ApiQueryBuilder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MedicineApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        $paginator = ApiQueryBuilder::paginate(
            Medicine::query()
                ->where('status', MedicineStatus::Active)
                ->with(['category', 'group', 'dosageForm', 'unit', 'manufacturer'])
                ->withSum(['stocks as total_stock' => fn ($query) => $query
                    ->where('quantity', '>', 0)
                    ->where(function ($stocks): void {
                        $stocks->whereNull('expired_at')
                            ->orWhereDate('expired_at', '>=', now()->toDateString());
                    })], 'quantity'),
            $request,
            ['barcode', 'name', 'generic_name', 'rack'],
            ['status', 'medicine_category_id', 'medicine_group_id', 'dosage_form_id', 'medicine_unit_id', 'medicine_manufacturer_id'],
            ['id', 'barcode', 'name', 'selling_price', 'minimum_stock', 'created_at', 'updated_at'],
            'name'
        );

        return ApiResponse::paginated($paginator, MedicineResource::class);
    }

    public function show(Medicine $medicine): JsonResponse
    {
        Gate::authorize('view', $medicine);

        $medicine->load(['category', 'group', 'dosageForm', 'unit', 'manufacturer'])
            ->loadSum(['stocks as total_stock' => fn ($query) => $query
                ->where('quantity', '>', 0)
                ->where(function ($stocks): void {
                    $stocks->whereNull('expired_at')
                        ->orWhereDate('expired_at', '>=', now()->toDateString());
                })], 'quantity');

        return ApiResponse::success(new MedicineResource($medicine), 'Data produk berhasil diambil.');
    }
}
