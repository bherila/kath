<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use App\Uploads\Gpx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrackTest extends TestCase
{
    use RefreshDatabase;

    private const HOME = ['lat' => 39.0012, 'lon' => -106.0034];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('uploads');
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'editor-1']));
    }

    public function test_distance_climb_and_high_point_come_from_the_file(): void
    {
        // North for about 5 km and back, climbing 500 m with a dip of 100 m on the way.
        $track = $this->upload(self::gpx(self::outAndBack()))->assertCreated()->json();

        $this->assertEqualsWithDelta(10_007, $track['whole']['distance'], 20);
        $this->assertEqualsWithDelta(700, $track['whole']['gain'], 25);
        $this->assertEqualsWithDelta(3500, $track['whole']['high'], 3);
        $this->assertSame('Morning run.gpx', $track['name']);
    }

    public function test_gps_noise_on_flat_ground_is_not_counted_as_climbing(): void
    {
        $points = [];
        foreach (self::outAndBack() as $i => $point) {
            $points[] = [...$point, 'ele' => 1600 + [0, 3, -2, 2, -3][$i % 5]];
        }

        $this->assertSame(0, $this->upload(self::gpx($points))->json('whole.gain'));
    }

    public function test_a_hidden_start_cannot_be_found_from_anything_readers_get(): void
    {
        $track = $this->upload(self::gpx(self::outAndBack()))->json();
        Post::factory()->create(['html' => '<div data-track="'.$track['hidden']['key'].'"></div>']);
        $this->app['auth']->forgetGuards();

        ['lines' => $lines] = $this->get("/tracks/{$track['hidden']['key']}.json")->assertOk()->json();

        $points = array_merge(...$lines);
        $nearest = min(array_map(fn (array $point): float => Gpx::distance(self::HOME, ['lat' => $point[0], 'lon' => $point[1]]), $points));
        $this->assertGreaterThan(400, $nearest);
        $this->assertLessThan(1300, $nearest);

        // Neither the distances nor the total may say how much is missing.
        $this->assertSame(0, $points[0][3]);
        $this->assertSame($track['hidden']['distance'], $points[array_key_last($points)][3]);
        $this->assertLessThan($track['whole']['distance'] - 800, $track['hidden']['distance']);
        $this->assertCount(3, array_unique([$track['key'], $track['hidden']['key'], $track['whole']['key']]));
        $this->get("/tracks/{$track['key']}.json")->assertNotFound();
        $this->get("/files/{$track['key']}")->assertNotFound();
    }

    public function test_passing_the_start_again_midway_is_hidden_too(): void
    {
        $lap = self::outAndBack();

        ['lines' => $lines] = $this->get('/tracks/'.$this->upload(self::gpx([...$lap, ...$lap]))->json('hidden.key').'.json')->json();

        $this->assertCount(2, $lines);
        // The gap adds no distance.
        $this->assertSame($lines[0][array_key_last($lines[0])][3], $lines[1][0][3]);
    }

    public function test_a_track_that_stays_near_home_can_only_be_shown_whole(): void
    {
        $track = $this->upload(self::gpx(array_slice(self::outAndBack(), 0, 20)))->assertCreated()->json();

        $this->assertNull($track['hidden']);
        $this->assertGreaterThan(0, $track['whole']['distance']);
    }

    public function test_the_download_holds_only_what_the_map_shows(): void
    {
        $track = $this->upload(self::gpx(self::outAndBack()))->json();
        Post::factory()->create(['html' => '<div data-track="'.$track['hidden']['key'].'"></div>']);
        $this->app['auth']->forgetGuards();

        $response = $this->get("/tracks/{$track['hidden']['key']}.gpx")->assertOk();

        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('<time>', (string) $response->getContent());
        $this->assertStringNotContainsString('Morning run', (string) $response->getContent());
        $file = UploadedFile::fake()->createWithContent('again.gpx', (string) $response->getContent());
        $this->assertGreaterThan(400, Gpx::distance(self::HOME, Gpx::read($file->getRealPath())[0][0][0]));
        $this->get('/tracks/'.str_repeat('a', 20).'.gpx')->assertNotFound();
    }

    public function test_nothing_from_the_file_but_places_and_elevations_is_kept(): void
    {
        $this->upload(self::gpx(self::outAndBack()))->assertCreated();

        foreach (Storage::disk('uploads')->allFiles() as $path) {
            $content = (string) Storage::disk('uploads')->get($path);
            $this->assertMatchesRegularExpression('/^\{"lines":\[[-\d.,\[\]]+\]\}$/', $content);
            $this->assertCount(4, json_decode($content, true)['lines'][0][0]);
        }
        $this->assertCount(2, Storage::disk('uploads')->allFiles());
    }

    public function test_tracks_can_be_cached_briefly_and_set_no_cookies(): void
    {
        $key = $this->upload(self::gpx(self::outAndBack()))->json('hidden.key');

        Post::factory()->create(['html' => '<div data-track="'.$key.'"></div>']);
        $response = $this->get("/tracks/{$key}.json")->assertOk()->assertHeader('Content-Type', 'application/json');

        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_planned_routes_and_files_without_elevation_work(): void
    {
        $points = implode('', array_map(fn (array $point): string => "<rtept lat=\"{$point['lat']}\" lon=\"{$point['lon']}\"/>", self::outAndBack()));

        $this->upload("<gpx><rte>{$points}</rte></gpx>")->assertCreated()
            ->assertJson(['whole' => ['gain' => null, 'high' => null]]);
    }

    /** @return array<string, array{string, string}> */
    public static function refusedFiles(): array
    {
        return [
            'not XML' => ['hello', 'could not be read'],
            'cut short' => ['<gpx><trk><trkseg><trkpt lat="1" lon="1"/>', 'could not be read'],
            'no track' => ['<gpx><wpt lat="1" lon="1"/></gpx>', 'no track'],
            'one place' => ['<gpx><trk><trkseg><trkpt lat="1" lon="1"/><trkpt lat="1" lon="1"/></trkseg></trk></gpx>', 'no track'],
            'not on Earth' => ['<gpx><trk><trkseg><trkpt lat="91" lon="1"/><trkpt lat="x" lon="2"/></trkseg></trk></gpx>', 'no track'],
            'reads another file' => ['<!DOCTYPE gpx [<!ENTITY a SYSTEM "file:///etc/hostname">]><gpx><trk><trkseg><trkpt lat="1" lon="1"><ele>&a;</ele></trkpt></trkseg></trk></gpx>', 'not a GPX file'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_unreadable_files_are_refused_with_a_reason(string $content, string $reason): void
    {
        $response = $this->upload($content)->assertUnprocessable();

        $this->assertStringContainsString($reason, (string) $response->json('message'));
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        $this->assertSame(0, Upload::query()->count());
    }

    public function test_only_gpx_files_from_editors_are_accepted(): void
    {
        $this->upload(self::gpx(self::outAndBack()), 'track.xml')->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->upload(self::gpx(self::outAndBack()))->assertForbidden();
    }

    public function test_a_post_loads_the_map_script_only_if_it_has_a_track(): void
    {
        $track = $this->upload(self::gpx(self::outAndBack()))->json();
        $post = Post::factory()->draft()->create();
        $save = fn (string $html): TestResponse => $this->putJson("/admin/posts/{$post->slug}/draft", [
            'blocks' => [['type' => 'Track', 'props' => ['id' => 't', 'track' => ['key' => $track['key'], 'whole' => 'x']]]],
            'html' => $html,
            'revision' => $post->refresh()->draft_revision,
        ])->assertOk();
        $tracks = function () use ($post): int {
            $html = (string) $this->get("/blog/{$post->slug}?draft=1")->assertOk()->getContent();

            return substr_count($html, 'data-track=');
        };

        $save('<div class="block-track" data-track="'.$track['hidden']['key'].'"><div class="track-map"></div></div>');
        $this->assertSame(1, $tracks());
        $this->assertSame($track, $post->refresh()->draft[0]['props']['track']);
        $this->assertSame('hidden', $post->draft[0]['props']['ends']);

        $save('<div class="block-track" data-track="../files/x" data-other="1"></div><p data-track="'.$track['hidden']['key'].'">Text</p>');
        $this->assertSame(0, $tracks());
    }

    public function test_the_policy_allows_the_map_images(): void
    {
        $this->assertMatchesRegularExpression("/img-src 'self' https:\/\/tile\.opentopomap\.org(;|$)/", (string) $this->get('/')->headers->get('Content-Security-Policy'));
    }

    private function upload(string $gpx, string $name = 'Morning run.gpx'): TestResponse
    {
        return $this->post('/admin/tracks', ['track' => UploadedFile::fake()->createWithContent($name, $gpx)], ['Accept' => 'application/json']);
    }

    /** @return list<array{lat: float, lon: float, ele: float}> A point about every 11 m */
    private static function outAndBack(): array
    {
        $out = [];
        for ($i = 0; $i <= 450; $i++) {
            // Up 300 m, down 100 m, up 300 m.
            $climb = match (true) {
                $i < 200 => $i * 1.5,
                $i < 250 => 300 - ($i - 200) * 2,
                default => 200 + ($i - 250) * 1.5,
            };
            $out[] = ['lat' => self::HOME['lat'] + $i * 0.0001, 'lon' => self::HOME['lon'], 'ele' => 3000 + $climb];
        }

        return [...$out, ...array_reverse($out)];
    }

    /** @param list<array{lat: float, lon: float, ele: float|int}> $points */
    private static function gpx(array $points): string
    {
        $xml = array_map(fn (array $point): string => sprintf(
            '<trkpt lat="%.6f" lon="%.6f"><ele>%.1f</ele><time>2026-07-04T12:00:00Z</time><extensions><gpxtpx:hr>151</gpxtpx:hr></extensions></trkpt>',
            $point['lat'], $point['lon'], $point['ele'],
        ), $points);

        return '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1"><trk><name>Morning run</name><trkseg>'.implode('', $xml).'</trkseg></trk></gpx>';
    }
}
