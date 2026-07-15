<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DoctorResource;
use App\Models\Doctor;
use App\Support\Api\ApiQueryBuilder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DoctorApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Doctor::class);

        $paginator = ApiQueryBuilder::paginate(
            Doctor::query(),
            $request,
            ['code', 'name', 'specialization', 'sip_number', 'str_number', 'phone', 'email'],
            ['status', 'specialization'],
            ['id', 'code', 'name', 'specialization', 'service_fee', 'created_at', 'updated_at'],
            'name'
        );

        return ApiResponse::paginated($paginator, DoctorResource::class);
    }

    public function show(string $doctor): JsonResponse
    {
        $doctor = Doctor::withoutGlobalScope('accessible_doctor')->findOrFail($doctor);

        Gate::authorize('view', $doctor);

        return ApiResponse::success(new DoctorResource($doctor), 'Data dokter berhasil diambil.');
    }
}
