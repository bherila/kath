<?php

namespace App\Analytics;

use App\Models\DailyPageView;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Locale;

final readonly class ReaderLocation
{
    private function __construct(public string $country, public string $city) {}

    public static function fromRequest(Request $request): ?self
    {
        if (! $request->isFromTrustedProxy() && ! self::hasEdgeMarker($request)) {
            return null;
        }

        $country = strtoupper($request->header('CF-IPCountry') ?? '');
        if (! preg_match('/^[A-Z]{2}$/D', $country) || in_array($country, ['XX', 'ZZ'], true)) {
            return null;
        }

        $city = trim($request->header('X-Reader-City') ?? '');
        if (! preg_match("/^\p{L}[\p{L}\p{M} .’'ʻʼ-]{0,95}$/uD", $city)) {
            $city = '';
        }

        return new self($country, $city);
    }

    // Some web servers replace REMOTE_ADDR before PHP runs. This opt-in marker
    // only vouches for analytics labels on the configured site, never forwarded IPs.
    private static function hasEdgeMarker(Request $request): bool
    {
        $digest = config('proxies.reader_edge_digest');
        $marker = $request->header('X-Reader-Edge');

        return is_string($digest) && is_string($marker) && preg_match('/^[a-f0-9]{64}$/D', $marker)
            && hash_equals($digest, hash('sha256', Site::current()->primary_host.':'.$marker));
    }

    public function increment(DailyPageView $row): void
    {
        DB::table('daily_page_locations')->upsert([[
            'daily_page_view_id' => $row->getKey(),
            'country' => $this->country,
            'city' => $this->city,
            'views' => 1,
        ]], ['daily_page_view_id', 'country', 'city'], ['views' => DB::raw('views + 1')]);
    }

    public static function report(string $subject, string $start, string $end): array
    {
        // Start from the site-scoped parent query. Only individual subjects have location rows.
        $parents = DailyPageView::query()->select('id')->whereBetween('day', [$start, $end])
            ->when($subject !== 'site', fn ($query) => $query->where('subject', $subject));
        $base = DB::table('daily_page_locations')->whereIn('daily_page_view_id', $parents);
        $countries = (clone $base)->selectRaw('country, SUM(views) AS total')
            ->groupBy('country')->orderByDesc('total')->orderBy('country')->get();
        $cities = (clone $base)->where('city', '<>', '');

        return [
            'Countries' => [
                'covered' => $countries->sum('total'),
                'rows' => $countries->take(10)->mapWithKeys(static function ($row): array {
                    $name = class_exists(Locale::class) ? Locale::getDisplayRegion('und_'.$row->country, 'en') : null;
                    $label = $name && $name !== $row->country ? $name.' · '.$row->country : $row->country;

                    return [$label => (int) $row->total];
                }),
            ],
            'Cities' => [
                'covered' => (clone $cities)->sum('views'),
                'rows' => $cities->selectRaw('country, city, SUM(views) AS total')
                    ->groupBy('country', 'city')->orderByDesc('total')->orderBy('city')->orderBy('country')
                    ->limit(10)->get()->mapWithKeys(fn ($row) => [$row->city.', '.$row->country => (int) $row->total]),
            ],
        ];
    }
}
