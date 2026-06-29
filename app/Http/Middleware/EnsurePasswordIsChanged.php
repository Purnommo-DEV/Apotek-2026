<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->force_password_change && ! $request->routeIs('password.force.*', 'logout')) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Silakan ubah password sebelum melanjutkan.',
                    'redirect' => route('password.force.edit'),
                ], 409);
            }

            return redirect()->route('password.force.edit');
        }

        return $next($request);
    }
}
