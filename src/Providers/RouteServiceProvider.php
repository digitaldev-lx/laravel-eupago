<?php

declare(strict_types=1);

namespace DigitaldevLx\LaravelEupago\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        parent::boot();
    }

    public function map(): void
    {
        // The callback is a machine-to-machine webhook: it does not need the
        // `web` group (session, cookies, CSRF). Security middleware (throttle,
        // IP allowlist) is attached at the route level in routes/web.php.
        Route::prefix('eupago')
            ->name('eupago.')
            ->group(__DIR__.'/../../routes/web.php');
    }
}
