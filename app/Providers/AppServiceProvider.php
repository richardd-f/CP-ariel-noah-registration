<?php

namespace App\Providers;

use App\Auth\SupabaseGuard;
use App\Services\SupabaseAuthService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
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
        Auth::extend('supabase', function (Application $app, string $name, array $config): SupabaseGuard {
            $provider = Auth::createUserProvider($config['provider'] ?? null);

            $guard = new SupabaseGuard(
                provider: $provider,
                request: $app->make('request'),
                supabaseAuth: $app->make(SupabaseAuthService::class),
            );

            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });
    }
}
