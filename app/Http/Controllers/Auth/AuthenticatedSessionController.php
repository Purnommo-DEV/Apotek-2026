<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, AuthenticationService $authenticationService): JsonResponse|RedirectResponse
    {
        $user = $authenticationService->login(
            $request->only('email', 'password'),
            $request->boolean('remember'),
            $request
        );

        $redirectUrl = $user->force_password_change
            ? route('password.force.edit')
            : ($user->hasRole('kasir') ? route('sales.index') : route('dashboard'));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Login berhasil.',
                'redirect' => $redirectUrl,
            ]);
        }

        return redirect()->intended($redirectUrl);
    }

    public function destroy(Request $request, AuthenticationService $authenticationService): JsonResponse|RedirectResponse
    {
        $authenticationService->logout($request);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Logout berhasil.',
                'redirect' => route('login'),
            ]);
        }

        return redirect()->route('login')->with('status', 'Logout berhasil.');
    }
}
