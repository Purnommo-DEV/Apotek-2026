<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForcePasswordChangeRequest;
use App\Services\Auth\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ForcePasswordChangeController extends Controller
{
    public function edit(): View
    {
        return view('auth.force-password-change');
    }

    public function update(ForcePasswordChangeRequest $request, AuthenticationService $authenticationService): JsonResponse|RedirectResponse
    {
        $authenticationService->changeForcedPassword($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Password berhasil diperbarui.',
                'redirect' => route('dashboard'),
            ]);
        }

        return redirect()->route('dashboard')->with('status', 'Password berhasil diperbarui.');
    }
}
