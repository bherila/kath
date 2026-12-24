<?php

namespace App\Providers;

use App\Services\Wedding\Backup\BackupMonitor;
use App\Services\Wedding\Backup\StaleBackupException;
use App\Support\WeddingGuest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Csp\AddCspHeaders;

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
        // Register the Spatie CSP middleware globally if the HTTP kernel is available.
        if ($this->app->bound(Kernel::class)) {
            $this->app->make(Kernel::class)
                ->pushMiddleware(AddCspHeaders::class);
        }

        $this->configureWeddingRateLimits();

        // An overdue backup turns /up red. The scheduled check cannot report
        // that the scheduler itself has stopped; an uptime monitor on /up can.
        Event::listen(function (DiagnosingHealth $event): void {
            $monitor = $this->app->make(BackupMonitor::class);
            if ($monitor->enabled() && ($reason = $monitor->staleReason()) !== null) {
                throw new StaleBackupException($reason);
            }
        });
    }

    /**
     * Named limiters, each with its own key. The numeric `throttle:N,M` form
     * keys every guest request by IP alone, so all such routes share one
     * counter — and wedding guests on venue Wi-Fi share one IP.
     */
    private function configureWeddingRateLimits(): void
    {
        // Generous per IP: a whole venue may enter from the same address.
        RateLimiter::for('wedding-enter', fn (Request $request): Limit => Limit::perMinute(120)
            ->by('wedding-enter|'.$request->ip()));

        // Per guest session: one large video signs a part per 16 MB.
        RateLimiter::for('wedding-uploads', function (Request $request): Limit {
            $guest = WeddingGuest::fromSession($request->session());

            return Limit::perMinute(600)->by('wedding-uploads|'.($guest?->tokenHash() ?? $request->ip()));
        });

        // Browser diagnostics: plenty for a big batch, not a log flood. The
        // IP ceiling matters because guest sessions are free to mint.
        RateLimiter::for('wedding-client-events', function (Request $request): array {
            $guest = WeddingGuest::fromSession($request->session());

            return [
                Limit::perMinute(60)->by('wedding-client-events|guest|'.($guest?->tokenHash() ?? $request->ip())),
                Limit::perMinute(120)->by('wedding-client-events|ip|'.$request->ip()),
            ];
        });
    }
}
