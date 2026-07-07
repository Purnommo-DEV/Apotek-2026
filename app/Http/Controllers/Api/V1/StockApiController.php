<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StockResource;
use App\Models\MedicineStock;
use App\Support\Api\ApiQueryBuilder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $paginator = ApiQueryBuilder::paginate(
            MedicineStock::query()->with(['branch', 'warehouse', 'medicine']),
            $request,
            ['batch_number'],
            ['branch_id', 'warehouse_id', 'medicine_id'],
            ['id', 'expired_at', 'received_at', 'quantity', 'created_at', 'updated_at'],
            'expired_at'
        );

        return ApiResponse::paginated($paginator, StockResource::class);
    }

    public function show(MedicineStock $stock): JsonResponse
    {
        $stock->load(['branch', 'warehouse', 'medicine']);

        return ApiResponse::success(new StockResource($stock), 'Data stok berhasil diambil.');
    }
}
