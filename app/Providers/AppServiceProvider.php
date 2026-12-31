<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        // Melindungi jatah pemakaian layanan AI, bukan server ini.
        RateLimiter::for('ask', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id)
            ->response(fn () => to_route('ask.create')->withInput()->withErrors(['question' => 'Terlalu banyak pertanyaan dalam satu menit. Coba lagi sebentar lagi.'])));

        // Dipakai di route (backend) dan di Blade lewat @can (frontend), jadi aturannya satu tempat.
        Gate::define('submit-trades', fn (User $user) => $user->hasRole(UserRole::Operator));
        Gate::define('review-trades', fn (User $user) => $user->hasRole(UserRole::Verifikator));
        Gate::define('view-unpublished', fn (User $user) => $user->hasRole(UserRole::Operator) || $user->hasRole(UserRole::Verifikator));
    }
}
