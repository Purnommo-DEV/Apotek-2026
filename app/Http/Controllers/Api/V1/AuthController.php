<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $user = User::query()
            ->with(['roles.permissions', 'branches'])
            ->where('email', $credentials['email'])
            ->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            return ApiResponse::error('Email atau password tidak sesuai.', Response::HTTP_UNAUTHORIZED);
        }

        if ($user->status !== UserStatus::Active) {
            return ApiResponse::error('Akun pengguna tidak aktif.', Response::HTTP_FORBIDDEN);
        }

        $plainToken = 'aptk_'.Str::random(64);
        $expiresAt = isset($credentials['expires_in_days'])
            ? now()->addDays((int) $credentials['expires_in_days'])
            : null;

        $token = ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => $credentials['device_name'] ?? $request->userAgent() ?? 'API Client',
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => ['*'],
            'expires_at' => $expiresAt,
        ]);

        $user->forceFill(['last_login_at' => now()])->save();

        return ApiResponse::success([
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'expires_at' => $token->expires_at?->toJSON(),
            'user' => $this->userPayload($user->refresh()->load(['roles.permissions', 'branches'])),
        ], 'Login API berhasil.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing(['roles.permissions', 'branches']);

        return ApiResponse::success($this->userPayload($user), 'Profil pengguna berhasil diambil.');
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken|null $token */
        $token = $request->attributes->get('api_token');
        $token?->forceFill(['revoked_at' => now()])->save();

        return ApiResponse::success(null, 'Logout API berhasil.');
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => [
                'value' => $user->status->value,
                'label' => $user->status->label(),
            ],
            'force_password_change' => (bool) $user->force_password_change,
            'roles' => $user->roles->pluck('name')->values(),
            'permissions' => $user->roles
                ->flatMap(fn ($role) => $role->permissions->pluck('name'))
                ->unique()
                ->values(),
            'branches' => $user->branches->map(fn ($branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'is_primary' => (bool) ($branch->pivot?->is_primary ?? false),
                'status' => $branch->pivot?->status,
            ])->values(),
        ];
    }
}
