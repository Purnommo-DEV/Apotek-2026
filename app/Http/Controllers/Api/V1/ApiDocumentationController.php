<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ApiDocumentationController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'version' => 'v1',
            'authentication' => [
                'type' => 'Bearer Token',
                'login' => 'POST /api/v1/auth/login',
                'header' => 'Authorization: Bearer {access_token}',
                'authorization' => 'Token ability, current permission, policy, and branch ownership are enforced.',
                'expiry' => 'Every token has a finite expiry and logout revokes the current token.',
            ],
            'response_format' => [
                'success' => 'boolean',
                'message' => 'string',
                'data' => 'object|array|null',
                'meta.pagination' => 'available on paginated endpoints',
                'errors' => 'available on failed validation or API errors',
            ],
            'query_parameters' => [
                'search' => 'Free text search on supported fields.',
                'filter[field]' => 'Exact filter, for example filter[status]=active.',
                'sort' => 'Comma-separated fields. Prefix with - for descending, for example sort=-created_at,name.',
                'page' => 'Pagination page number.',
                'per_page' => 'Pagination size, 1-100.',
            ],
            'endpoints' => [
                ['method' => 'POST', 'path' => '/api/v1/auth/login', 'auth' => false],
                ['method' => 'POST', 'path' => '/api/v1/auth/logout', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/auth/me', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/docs', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/patients', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/patients/{patient}', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/medicines', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/medicines/{medicine}', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/doctors', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/doctors/{doctor}', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/sales', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/sales/{sale}', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/stocks', 'auth' => true],
                ['method' => 'GET', 'path' => '/api/v1/stocks/{stock}', 'auth' => true],
            ],
        ], 'Dokumentasi API berhasil diambil.');
    }
}
