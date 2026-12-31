<?php

namespace App\Http\Controllers\Admin;

use App\Health\ContentHealth;
use App\Http\Controllers\Controller;
use App\Models\Site;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ContentHealthController extends Controller
{
    public function index(ContentHealth $health): View
    {
        return view('admin.health', $health->review() + [
            'lastCheck' => Cache::get('site.'.Site::currentId().'.health.last-check') ?? DB::table('external_link_checks')->where('site_id', Site::currentId())->max('checked_at'),
        ]);
    }

    public function ignore(string $key, ContentHealth $health): RedirectResponse
    {
        abort_unless(isset($health->report()[$key]), 404);
        DB::table('ignored_health_issues')->where('site_id', Site::currentId())->insertOrIgnore(['site_id' => Site::currentId(), 'fingerprint' => $key]);

        return to_route('admin.health.index')->with('status', 'Issue ignored. You can undo this under Ignored.');
    }

    public function restore(string $key): RedirectResponse
    {
        DB::table('ignored_health_issues')->where('site_id', Site::currentId())->where('fingerprint', $key)->delete();

        return to_route('admin.health.index')->with('status', 'Issue restored.');
    }
}
