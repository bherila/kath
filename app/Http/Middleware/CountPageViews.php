<?php

namespace App\Http\Middleware;

use App\Analytics\ReaderLocation;
use App\Layouts\LayoutLibrary;
use App\Models\DailyPageView;
use App\Models\Post;
use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

use function Illuminate\Support\defer;

final class CountPageViews
{
    public const COOKIE = '__Host-kath-readers';

    public function handle(Request $request, Closure $next): HttpResponse
    {
        $response = $next($request);
        if (! $response instanceof Response || ! $response->isOk() || ! $this->isNavigation($request)) {
            return $response;
        }

        $view = $response->getOriginalContent();
        $subject = $view instanceof View ? $this->subject($view, $request) : null;
        if ($subject === null || Gate::allows('edit-site')) {
            return $response;
        }

        $day = now('UTC')->toDateString();
        $browser = $this->consentingBrowser($request);
        $location = ReaderLocation::fromRequest($request);
        $site = Site::current();
        defer(static function () use ($site, $day, $subject, $browser, $location): void {
            try {
                $site->run(fn () => DailyPageView::record($day, $subject, $browser, $location));
            } catch (Throwable) {
                // A failed counter must not break reading or log SQL parameters.
                error_log('Daily page view counters unavailable.');
            }
        });

        return $response;
    }

    private function subject(View $view, Request $request): ?string
    {
        // Use the published model already resolved by the controller, including
        // custom homepages. Never use arbitrary paths or query strings as keys.
        if ($view->name() === 'blog.show') {
            $data = $view->getData();
            $post = $data['post'] ?? null;

            return ($data['viewing'] ?? null) === 'published' && $post instanceof Post
                ? DailyPageView::subject($post) : null;
        }

        return match ($request->route()?->getName()) {
            'home', 'blog.index', 'contact' => $request->route()->getName(),
            'category' => 'category:'.$request->route('category'),
            default => null,
        };
    }

    private function isNavigation(Request $request): bool
    {
        return $request->isMethod('GET') && ! $request->has('draft')
            && $request->header('Sec-Fetch-Mode') === 'navigate'
            && $request->header('Sec-Fetch-Dest') === 'document'
            && ! $request->hasHeader('Purpose') && ! $request->hasHeader('Sec-Purpose')
            && ! $request->hasHeader('X-Moz')
            && ! preg_match('/bot|spider|crawler|monitor|headless|lighthouse|uptime/i', (string) $request->userAgent());
    }

    private function consentingBrowser(Request $request): ?string
    {
        if ($request->header('DNT') === '1' || $request->header('Sec-GPC') === '1' || ! config('app.key')) {
            return null;
        }

        $id = $request->cookie(self::COOKIE);

        // Without the privacy choices on the site, a reader could not withdraw permission.
        return is_string($id) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $id)
            && LayoutLibrary::shows('privacy') ? $id : null;
    }
}
