<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        if (! is_string($plainToken) || trim($plainToken) === '') {
            return ApiResponse::error('Token API dibutuhkan.', Response::HTTP_UNAUTHORIZED);
        }

        $token = ApiToken::query()
            ->with('user.roles.permissions')
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();

        if ($token === null || ! $token->isUsable()) {
            return ApiResponse::error('Token API tidak valid atau sudah kedaluwarsa.', Response::HTTP_UNAUTHORIZED);
        }

        if ($token->user->force_password_change) {
            return ApiResponse::error('Password wajib diubah sebelum menggunakan API.', Response::HTTP_FORBIDDEN);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('api_token', $token);
        $request->setUserResolver(fn () => $token->user);
        Auth::setUser($token->user);

        return $next($request);
    }
}
