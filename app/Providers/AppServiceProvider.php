<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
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
        // Dipakai di route (backend) dan di Blade lewat @can (frontend), jadi aturannya satu tempat.
        Gate::define('submit-trades', fn (User $user) => $user->hasRole(UserRole::Operator));
        Gate::define('review-trades', fn (User $user) => $user->hasRole(UserRole::Verifikator));
        Gate::define('view-unpublished', fn (User $user) => $user->hasRole(UserRole::Operator) || $user->hasRole(UserRole::Verifikator));
    }
}
