<?php

namespace App\Providers;

use App\Collections\CatalogChanging;
use App\Collections\Presentation;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Csp\AddCspHeaders;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Let the bridge handle exact origins and preflights on its route only.
        HandleCors::skipWhen(static fn (Request $request): bool => $request->is('api/v1/mcp'));

        Event::listen(CatalogChanging::class, [Presentation::class, 'changed']);
        Gate::define('edit-site', fn (User $user): bool => $user->isEditor());

        // Register the Spatie CSP middleware globally if the HTTP kernel is available.
        if ($this->app->bound(Kernel::class)) {
            $this->app->make(Kernel::class)
                ->pushMiddleware(AddCspHeaders::class);
        }
    }
}
