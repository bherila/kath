<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\ReaderLocation;
use App\Http\Controllers\Controller;
use App\Models\DailyPageView;
use App\Models\Post;
use App\Models\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AnalyticsController extends Controller
{
    private const WINDOWS = [7, 30, 90];

    public function __invoke(Request $request, ?Post $post = null): Response
    {
        $window = $request->query('days');
        $days = in_array($window, array_map('strval', self::WINDOWS), true) ? (int) $window : 30;
        $end = now('UTC')->toImmutable();
        $start = $end->subDays($days - 1);
        $subject = $post ? DailyPageView::subject($post) : 'site';
        [$records, $locations] = DB::transaction(static fn () => [
            DailyPageView::query()->where('subject', $subject)
                ->whereBetween('day', [$start->subDays($days)->toDateString(), $end->toDateString()])
                ->get(['day', 'views', 'opted_in_views', 'browsers'])->keyBy('day'),
            ReaderLocation::report($subject, $start->toDateString(), $end->toDateString()),
        ]);
        $previous = $records->where('day', '<', $start->toDateString())->sum('views');
        $series = collect(range(0, $days - 1))->map(function (int $offset) use ($start, $records): array {
            $date = $start->addDays($offset);
            $row = $records->get($date->toDateString());

            return [
                'date' => $date,
                'views' => $row->views ?? 0,
                'consented' => $row->opted_in_views ?? 0,
                'browsers' => $row->browsers ?? 0,
            ];
        });

        return response()->view('admin.analytics', [
            'post' => $post, 'windows' => self::WINDOWS, 'days' => $days,
            'start' => $start, 'end' => $end, 'series' => $series,
            'views' => $series->sum('views'), 'previous' => $previous,
            'locations' => $locations,
            'peak' => $series->sortByDesc('views')->first(),
            'rankings' => $post ? [] : $this->rankings($start->toDateString(), $end->toDateString()),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function rankings(string $start, string $end): array
    {
        $totals = DailyPageView::query()->whereBetween('day', [$start, $end])->where('subject', '!=', 'site')
            ->selectRaw('subject, SUM(views) AS total')->groupBy('subject')
            ->orderByDesc('total')->orderBy('subject')->get();
        $groups = $totals->groupBy(fn (DailyPageView $row) => match (str($row->subject)->before(':')->toString()) {
            'post' => 'Top posts',
            'page' => 'Top pages',
            default => 'Site sections',
        })->map(fn (Collection $group) => $group->take(10));

        $ids = $groups->flatten(1)->map(fn ($row) => (int) str($row->subject)->after(':')->toString())->filter();
        $posts = Post::query()->whereKey($ids->all())->get(['id', 'title', 'slug', 'page_path'])->keyBy('id');
        $sections = ['home' => 'Latest posts homepage', 'blog.index' => 'All posts', 'contact' => 'Contact'];
        foreach (SiteSettings::categories() as $slug => $name) {
            $sections['category:'.$slug] = $name;
        }

        $result = [];
        foreach (['Top posts', 'Top pages', 'Site sections'] as $label) {
            $result[$label] = $groups->get($label, collect())->map(function (DailyPageView $row) use ($posts, $sections): array {
                $entry = $posts->get((int) str($row->subject)->after(':')->toString());

                return [
                    'entry' => $entry,
                    'title' => $entry?->title ?? $sections[$row->subject] ?? 'Removed content',
                    'views' => $row->total,
                ];
            });
        }

        return $result;
    }
}
