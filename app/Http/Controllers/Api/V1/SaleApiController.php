<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SaleResource;
use App\Models\Sale;
use App\Support\Api\ApiQueryBuilder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SaleApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        $paginator = ApiQueryBuilder::paginate(
            Sale::query()->with(['branch', 'patient', 'cashier']),
            $request,
            ['sale_number'],
            ['branch_id', 'patient_id', 'cashier_id', 'payment_method', 'status'],
            ['id', 'sale_number', 'sale_date', 'grand_total', 'created_at', 'updated_at'],
            '-sale_date'
        );

        return ApiResponse::paginated($paginator, SaleResource::class);
    }

    public function show(string $sale): JsonResponse
    {
        $sale = Sale::withoutGlobalScope('accessible_branch')->findOrFail($sale);
        Gate::authorize('view', $sale);
        $sale->load(['branch', 'patient', 'cashier', 'items.medicine']);

        return ApiResponse::success(new SaleResource($sale), 'Data penjualan berhasil diambil.');
    }
}
