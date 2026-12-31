<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(): View
    {
        return view('auth.login', [
            'demoRoles' => config('trade.demo_login')
                ? array_filter(UserRole::cases(), fn (UserRole $role) => $this->demoAccounts($role)->exists())
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = 'login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        if (! Auth::attempt([...$credentials, 'is_active' => true])) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    /** Masuk sebagai akun demo dari UserSeeder. Akun lain tidak bisa dibuka lewat sini. */
    public function demo(Request $request): RedirectResponse
    {
        abort_unless(config('trade.demo_login'), 404);

        $role = $request->validate(['role' => ['required', Rule::enum(UserRole::class)]])['role'];
        Auth::login($this->demoAccounts(UserRole::from($role))->firstOrFail());
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    /** @return Builder<User> */
    private function demoAccounts(UserRole $role): Builder
    {
        return User::where('role', $role)->where('is_active', true)->where('email', 'like', '%@example.test')->orderBy('id');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
