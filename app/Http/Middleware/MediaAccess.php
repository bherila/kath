<?php

namespace App\Http\Middleware;

use App\Uploads\PublishedMedia;
use Closure;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class MediaAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (PublishedMedia::visible($request->route('key'))) {
            $request->attributes->set('published_media', true);

            return $next($request);
        }

        // A request for an unpublished file never goes through the public CDN path.
        $preview = function (Request $request) use ($next): Response {
            if (! Gate::allows('edit-site')) {
                return response('', 404, ['Cache-Control' => 'private, no-store']);
            }
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        };
        if (! $request->cookies->has(config('session.cookie'))) {
            return $preview($request);
        }

        return app(EncryptCookies::class)->handle($request, fn ($r) => app(StartSession::class)->handle($r, $preview));
    }
}
