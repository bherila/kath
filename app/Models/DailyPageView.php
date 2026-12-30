<?php

namespace App\Models;

use App\Analytics\DailyEstimate;
use App\Analytics\ReaderLocation;
use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class DailyPageView extends Model
{
    use BelongsToSite;

    public $timestamps = false;

    public static function subject(Post $post): string
    {
        return ($post->isPage() ? 'page:' : 'post:').$post->getKey();
    }

    public static function record(string $day, string $subject, ?string $browser, ?ReaderLocation $location = null): void
    {
        // Lock in the same order. A site-wide estimate cannot be obtained
        // by adding the counts of readers visiting multiple articles.
        $first = DB::transaction(static function () use ($day, $subject, $browser, $location): bool {
            $first = self::incrementViews($day, 'site', $browser);
            self::incrementViews($day, $subject, $browser, $location);

            return $first;
        }, 3);

        // Also clean up at the first view of each day if cron is unavailable.
        if ($first) {
            self::discardExpired();
        }
    }

    private static function incrementViews(string $day, string $subject, ?string $browser, ?ReaderLocation $location = null): bool
    {
        $key = ['site_id' => Site::currentId()] + compact('day', 'subject');
        $affected = self::query()->upsert([$key + ['views' => 1]], ['site_id', 'day', 'subject'], [
            'views' => DB::raw('views + 1'),
        ]);

        if ($browser !== null || $location !== null) {
            $row = self::query()->where($key)->lockForUpdate()->firstOrFail();
            $location?->increment($row);
            if ($browser !== null) {
                $row->opted_in_views++;
                $row->registers = DailyEstimate::add($row->registers, $day, $subject, $browser);
                $row->browsers = min($row->opted_in_views, DailyEstimate::count($row->registers));
                $row->save();
            }
        }

        // MariaDB reports one affected row for an insert and two for an update.
        return $affected === 1;
    }

    public static function discardExpired(): void
    {
        $today = now('UTC')->startOfDay();
        self::query()->where('day', '<', $today->toDateString())->whereNotNull('registers')->update(['registers' => null]);
        self::query()->where('day', '<', $today->subYearNoOverflow()->toDateString())->delete();
    }
}
