<?php

use App\Http\Middleware\CountPageViews;
use App\Http\Middleware\ResolveSite;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/** @return list<string>|string|null */
$resolveTrustedProxies = static function (mixed $setting, array $cloudflare): array|string|null {
    if (! is_string($setting) || trim($setting) === '') {
        return null;
    }
    $setting = trim($setting);
    if ($setting === '*' || $setting === '**') {
        return $setting;
    }
    $proxies = [];
    foreach (explode(',', $setting) as $entry) {
        $entry = trim($entry);
        if ($entry === 'cloudflare') {
            array_push($proxies, ...$cloudflare);
        } elseif ($entry !== '') {
            $proxies[] = $entry;
        }
    }

    return $proxies === [] ? null : array_values(array_unique($proxies));
};

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($resolveTrustedProxies): void {
        $middleware->append(ResolveSite::class);
        $middleware->web(append: [CountPageViews::class]);
        // Only this optional, client-generated preference is readable by JS.
        $middleware->encryptCookies(except: [CountPageViews::COOKIE]);

        // The editor saves text exactly as typed, including spaces and empty fields.
        $savesDraft = static fn (Request $request): bool => $request->is('admin/posts/*/draft');
        $middleware->trimStrings(except: [$savesDraft]);
        $middleware->convertEmptyStringsToNull(except: [$savesDraft]);

        // Rate limits key on the client IP. Behind Cloudflare
        // that is only correct when Cloudflare's addresses are trusted to
        // forward it; the origin answers direct connections too, so never trust
        // '*'. Configuration is not loaded yet at this point, hence the hook.
        app()->afterBootstrapping(LoadConfiguration::class, static function () use ($middleware, $resolveTrustedProxies): void {
            $proxies = $resolveTrustedProxies(config('proxies.trusted'), (array) config('proxies.cloudflare', []));
            if ($proxies !== null) {
                $middleware->trustProxies(at: $proxies,
                    headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);
            }
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
