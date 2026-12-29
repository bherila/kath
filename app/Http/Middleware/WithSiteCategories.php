<?php

namespace App\Http\Middleware;

use App\Models\SiteSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Prevent adding a page or assigning a category between the settings checks and save. */
final class WithSiteCategories
{
    public function handle(Request $request, Closure $next): Response
    {
        return DB::transaction(function () use ($request, $next): Response {
            SiteSettings::lock();

            return $next($request);
        });
    }
}
