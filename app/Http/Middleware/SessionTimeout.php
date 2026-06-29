<?php

namespace App\Http\Middleware;

use App\Services\Auth\AuthenticationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return $next($request);
        }

        $authenticationService = app(AuthenticationService::class);
        $lastActivity = (int) $request->session()->get('auth_last_activity', now()->timestamp);
        $timeoutSeconds = (int) config('session.lifetime', 120) * 60;

        if (now()->timestamp - $lastActivity > $timeoutSeconds) {
            $authenticationService->logout($request, 'timeout');

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Session berakhir. Silakan login kembali.',
                    'redirect' => route('login'),
                ], 419);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Session berakhir. Silakan login kembali.',
            ]);
        }

        $authenticationService->touchActivity($request);

        return $next($request);
    }
}
