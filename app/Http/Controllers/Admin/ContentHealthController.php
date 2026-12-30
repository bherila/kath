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
        $issues = $health->report();
        $ignored = array_fill_keys(DB::table('ignored_health_issues')->where('site_id', Site::currentId())->pluck('fingerprint')->all(), true);

        return view('admin.health', [
            'open' => array_diff_key($issues, $ignored),
            'ignored' => array_intersect_key($issues, $ignored),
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
