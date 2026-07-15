<?php

namespace App\Services\Auth;

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticationService
{
    public function login(array $credentials, bool $remember, Request $request): User
    {
        $email = strtolower((string) $credentials['email']);
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && ! $user->isActive()) {
            $this->recordFailedLogin($request, $email, $user, 'Akun tidak aktif.');

            throw ValidationException::withMessages([
                'email' => 'Akun Anda tidak aktif. Hubungi administrator.',
            ]);
        }

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password']], $remember)) {
            $this->recordFailedLogin($request, $email, $user, 'Email atau password tidak sesuai.');

            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak sesuai.',
            ]);
        }

        $request->session()->regenerate();

        /** @var User $authenticatedUser */
        $authenticatedUser = Auth::user();
        $history = $this->recordSuccessfulLogin($request, $authenticatedUser);

        $request->session()->put('auth_login_history_id', $history->id);
        $request->session()->put('auth_last_activity', now()->timestamp);

        $authenticatedUser->forceFill([
            'last_login_at' => now(),
        ])->save();

        return $authenticatedUser;
    }

    public function logout(Request $request, string $status = 'logout'): void
    {
        $this->markCurrentLoginAsEnded($request, $status);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function sendResetLink(string $email): string
    {
        $status = Password::sendResetLink(['email' => strtolower($email)]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => __($status),
            ]);
        }

        return __($status);
    }

    public function resetPassword(array $data): string
    {
        $status = Password::reset(
            $data,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'force_password_change' => false,
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => __($status),
            ]);
        }

        return __($status);
    }

    public function changeForcedPassword(User $user, array $data): void
    {
        $user->forceFill([
            'password' => $data['password'],
            'force_password_change' => false,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    public function touchActivity(Request $request): void
    {
        $request->session()->put('auth_last_activity', now()->timestamp);
    }

    public function recordApiLogin(Request $request, User $user): LoginHistory
    {
        return LoginHistory::query()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => $this->apiUserAgent($request),
            'logged_in_at' => now(),
            'status' => 'success',
        ]);
    }

    public function recordApiFailedLogin(Request $request, string $email, ?User $user, string $reason): void
    {
        LoginHistory::query()->create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => $this->apiUserAgent($request),
            'logged_in_at' => now(),
            'logged_out_at' => now(),
            'status' => 'failed',
            'failure_reason' => $reason,
        ]);
    }

    public function recordApiLogout(Request $request, User $user): void
    {
        $history = LoginHistory::query()
            ->where('user_id', $user->id)
            ->where('status', 'success')
            ->whereNull('logged_out_at')
            ->where('user_agent', $this->apiUserAgent($request))
            ->latest('logged_in_at')
            ->latest('id')
            ->first();

        $history?->forceFill([
            'logged_out_at' => now(),
            'status' => 'api_logout',
        ])->save();
    }

    private function recordSuccessfulLogin(Request $request, User $user): LoginHistory
    {
        return LoginHistory::query()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'logged_in_at' => now(),
            'status' => 'success',
        ]);
    }

    private function recordFailedLogin(Request $request, string $email, ?User $user, string $reason): void
    {
        LoginHistory::query()->create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'logged_in_at' => now(),
            'logged_out_at' => now(),
            'status' => 'failed',
            'failure_reason' => $reason,
        ]);
    }

    private function markCurrentLoginAsEnded(Request $request, string $status): void
    {
        $historyId = $request->session()->get('auth_login_history_id');

        if ($historyId === null) {
            return;
        }

        LoginHistory::query()
            ->whereKey($historyId)
            ->where('status', 'success')
            ->update([
                'logged_out_at' => now(),
                'status' => $status,
            ]);
    }

    private function apiUserAgent(Request $request): string
    {
        return 'API: '.((string) $request->userAgent() ?: 'Unknown Client');
    }
}
