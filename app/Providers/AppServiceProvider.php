<?php

namespace App\Providers;

use App\Core\Health\DependencyProbe;
use App\Core\Health\InfrastructureProbe;
use App\Core\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Signed verification and reset links use the configured trusted origin.
        \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
        \Illuminate\Support\Facades\URL::forceScheme(parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https');
    }
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext);
        $this->app->bind(DependencyProbe::class, InfrastructureProbe::class);
    }
}