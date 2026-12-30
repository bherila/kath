<?php

namespace App\Http\Middleware;

use App\Models\PageAddresses;
use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;

/** Runs after trusted proxies and before any session, binding or cookie-free media route. */
final class ResolveSite
{
    public function handle(Request $request, Closure $next): Response
    {
        if (count($request->headers->all('host')) !== 1 || ! $request->header('host')) {
            return $this->unknown();
        }
        try {
            $host = Site::normalize($request->getHost());
            $site = Site::resolve($host);
            $port = $request->getPort();
        } catch (InvalidArgumentException|SuspiciousOperationException) {
            return $this->unknown();
        }
        if (! $site || ($port !== ($request->isSecure() ? 443 : 80) && $port !== parse_url($site->origin(), PHP_URL_PORT))) {
            return $this->unknown();
        }

        $request->attributes->set(Site::class, $site);
        if ($host !== $site->primary_host || $request->getHost() !== $host) {
            if (! in_array($request->method(), ['GET', 'HEAD'], true) ||
                $request->is('admin', 'admin/*', 'login', 'logout', 'oauth', 'oauth/*', 'api', 'api/*') ||
                $request->has('draft') || $request->has('preview')) {
                return $this->unknown();
            }
            $path = $request->getPathInfo();
            $destination = PageAddresses::destination($path) ?? $path;
            $query = $request->getQueryString();

            return redirect()->away($site->origin().$destination.($query ? '?'.$query : ''), 301);
        }

        $settings = [
            'session.domain' => null,
            'bherila-auth.oauth_client.redirect_uri' => $site->origin().'/oauth/callback',
        ];
        $previous = config()->getMany(array_keys($settings));
        config($settings);
        URL::useOrigin($site->origin());
        URL::forceScheme(parse_url($site->origin(), PHP_URL_SCHEME));
        try {
            return $next($request);
        } finally {
            config($previous);
            URL::useOrigin(null);
            URL::forceScheme(null);
        }
    }

    private function unknown(): Response
    {
        return response('Not found', 404, ['Cache-Control' => 'no-store']);
    }
}
