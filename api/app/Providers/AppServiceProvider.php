<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('panel-login', fn ($request) => [
            Limit::perMinute(8)->by('account:'.hash('sha256',strtolower(trim((string)$request->string('email'))))),
            Limit::perMinute(60)->by('source:'.$request->ip()),
        ]);
        RateLimiter::for('panel-verify', fn ($request) => [
            Limit::perMinute(5)->by('verify:'.($request->session()->get('pending_login.id') ?? $request->session()->getId())),
            Limit::perMinute(60)->by('verify-source:'.$request->ip()),
        ]);
        Gate::define('manage-catalog', fn (User $user): bool => in_array($user->role, ['editor', 'admin'], true));
        Gate::define('manage-stores', fn (User $user): bool => $user->role === 'admin');
    }
}
