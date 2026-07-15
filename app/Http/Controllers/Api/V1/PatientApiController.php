<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PatientResource;
use App\Models\Patient;
use App\Support\Api\ApiQueryBuilder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PatientApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        $paginator = ApiQueryBuilder::paginate(
            Patient::query(),
            $request,
            ['patient_number', 'name', 'identity_number', 'phone', 'email'],
            ['status', 'gender', 'city', 'province'],
            ['id', 'patient_number', 'name', 'created_at', 'updated_at'],
            'name'
        );

        return ApiResponse::paginated($paginator, PatientResource::class);
    }

    public function show(string $patient): JsonResponse
    {
        $patient = Patient::withoutGlobalScope('accessible_patient')->findOrFail($patient);
        Gate::authorize('view', $patient);

        return ApiResponse::success(new PatientResource($patient), 'Data pasien berhasil diambil.');
    }
}
