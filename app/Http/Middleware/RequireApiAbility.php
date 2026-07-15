<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireApiAbility
{
    private const INTERNAL_ABILITIES = [
        'auth.logout',
        'profile.view',
        'docs.view',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $token = $request->attributes->get('api_token');
        $user = $request->user();

        if (! $token instanceof ApiToken || ! $user instanceof User || ! $token->hasAbility($ability)) {
            return ApiResponse::error('Ability API tidak diizinkan.', Response::HTTP_FORBIDDEN);
        }

        if (! in_array($ability, self::INTERNAL_ABILITIES, true) && ! $user->hasPermission($ability)) {
            return ApiResponse::error('Permission API tidak diizinkan.', Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
