<?php

namespace App\Console\Commands;

use App\Health\ContentHealth;
use App\Health\ExternalProbe;
use App\Models\Site;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CheckLinks extends Command
{
    protected $signature = 'health:check-links';

    protected $description = 'Check a bounded batch of published external links';

    public function handle(ContentHealth $health, ExternalProbe $probe): int
    {
        foreach (Site::available()->lazyById() as $site) {
            $status = $site->run(fn () => Cache::lock('site.'.$site->id.'.health.check', 600)
                ->get(fn () => $this->check($health, $probe)));
            if ($status === self::FAILURE) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function check(ContentHealth $health, ExternalProbe $probe): int
    {
        $prefix = 'site.'.Site::currentId().'.';
        $now = now('UTC');
        if (Cache::get($prefix.'health.completed-day') === $now->toDateString()) {
            return self::SUCCESS;
        }
        if (! extension_loaded('curl') || ! function_exists('gethostbynamel')) {
            $this->error('External link checks need PHP cURL and DNS lookup support.');

            return self::FAILURE;
        }
        $links = $health->publishedLinks();
        $today = $now->copy()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $previous = DB::table('external_link_checks')->where('site_id', Site::currentId())->get()->keyBy('url_hash');
        $due = array_diff_key($links, $previous->where('checked_at', '>=', $today->toDateTimeString())->all());
        // Oldest checks first so a busy day cannot starve links at the end of the list.
        uksort($due, fn ($a, $b) => ($previous->get($a)?->checked_at ?? '') <=> ($previous->get($b)?->checked_at ?? ''));
        $changed = [];
        foreach (array_slice($due, 0, 10, true) as $key => $url) {
            $last = $previous->get($key);
            $streak = $last && $last->checked_at >= $yesterday->toDateTimeString() ? $last->failed_days : 0;
            $changed[] = ['site_id' => Site::currentId(), 'url_hash' => $key, 'checked_at' => $now, 'failed_days' => $probe->reachable($url) ? 0 : min(65535, $streak + 1)];
        }
        if ($changed) {
            DB::table('external_link_checks')->where('site_id', Site::currentId())->upsert($changed, ['site_id', 'url_hash'], ['checked_at', 'failed_days']);
        }
        foreach (array_chunk(array_diff($previous->keys()->all(), array_keys($links)), 250) as $removed) {
            DB::table('external_link_checks')->where('site_id', Site::currentId())->whereIn('url_hash', $removed)->delete();
        }
        if (count($changed) === count($due)) {
            // Scan drafts once, with today's final external link results.
            $health->review();
            Cache::put($prefix.'health.completed-day', $now->toDateString(), $today->copy()->addDay());
        }
        Cache::forever($prefix.'health.last-check', $now->toDateTimeString());
        $this->info(count($changed).' external links checked.');

        return self::SUCCESS;
    }
}
