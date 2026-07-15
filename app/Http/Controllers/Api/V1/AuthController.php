<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auth\AuthenticationService;
use App\Services\Master\AuditTrailService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    private const API_PERMISSION_ABILITIES = [
        'patients.view',
        'medicines.view',
        'doctors.view',
        'sales.view',
        'stocks.view',
    ];

    public function __construct(
        private readonly AuthenticationService $authenticationService,
        private readonly AuditTrailService $auditTrailService
    ) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $email = strtolower((string) $credentials['email']);
        $user = User::query()
            ->with(['roles.permissions', 'branches'])
            ->where('email', $email)
            ->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            $this->authenticationService->recordApiFailedLogin($request, $email, $user, 'Email atau password tidak sesuai.');
            $this->recordAuthAudit($request, $user, 'auth.api_login_failed', 'login_failed', ['reason' => 'invalid_credentials']);

            return ApiResponse::error('Email atau password tidak sesuai.', Response::HTTP_UNAUTHORIZED);
        }

        if ($user->status !== UserStatus::Active) {
            $this->authenticationService->recordApiFailedLogin($request, $email, $user, 'Akun tidak aktif.');
            $this->recordAuthAudit($request, $user, 'auth.api_login_failed', 'login_failed', ['reason' => 'inactive_user']);

            return ApiResponse::error('Akun pengguna tidak aktif.', Response::HTTP_FORBIDDEN);
        }

        if ($user->force_password_change) {
            $this->authenticationService->recordApiFailedLogin($request, $email, $user, 'Password wajib diubah.');
            $this->recordAuthAudit($request, $user, 'auth.api_login_failed', 'login_failed', ['reason' => 'force_password_change']);

            return ApiResponse::error('Password wajib diubah melalui aplikasi web sebelum login API.', Response::HTTP_FORBIDDEN);
        }

        $plainToken = 'aptk_'.Str::random(64);
        $expiresInDays = (int) ($credentials['expires_in_days'] ?? config('auth.api_token_ttl_days', 30));
        $expiresAt = now()->addDays($expiresInDays);
        $abilities = $this->tokenAbilities($user);

        $token = ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => $credentials['device_name'] ?? $request->userAgent() ?? 'API Client',
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        $user->forceFill(['last_login_at' => now()])->save();
        $this->authenticationService->recordApiLogin($request, $user);
        $this->recordAuthAudit($request, $user, 'auth.api_login', 'login', [
            'device_name' => $token->name,
            'expires_at' => $token->expires_at?->toJSON(),
            'abilities' => $abilities,
        ]);

        return ApiResponse::success([
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'expires_at' => $token->expires_at?->toJSON(),
            'abilities' => $abilities,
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
        $this->authenticationService->recordApiLogout($request, $request->user());
        $this->recordAuthAudit($request, $request->user(), 'auth.api_logout', 'logout');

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

    /** @return list<string> */
    private function tokenAbilities(User $user): array
    {
        return [
            'auth.logout',
            'profile.view',
            'docs.view',
            ...array_values(array_filter(
                self::API_PERMISSION_ABILITIES,
                fn (string $ability): bool => $user->hasPermission($ability)
            )),
        ];
    }

    /** @param array<string, mixed> $after */
    private function recordAuthAudit(Request $request, ?User $user, string $event, string $action, array $after = []): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $user?->id,
            'auth',
            null,
            null,
            ['email' => strtolower((string) $request->input('email', $user?->email)), ...$after],
            'API authentication event.'
        );
    }
}
