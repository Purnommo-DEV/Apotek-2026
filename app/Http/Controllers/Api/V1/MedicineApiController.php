<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MedicineResource;
use App\Models\Medicine;
use App\Support\Api\ApiQueryBuilder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicineApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $paginator = ApiQueryBuilder::paginate(
            Medicine::query()
                ->with(['category', 'group', 'dosageForm', 'unit', 'manufacturer'])
                ->withSum('stocks as total_stock', 'quantity'),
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
        $medicine->load(['category', 'group', 'dosageForm', 'unit', 'manufacturer'])
            ->loadSum('stocks as total_stock', 'quantity');

        return ApiResponse::success(new MedicineResource($medicine), 'Data produk berhasil diambil.');
    }
}
