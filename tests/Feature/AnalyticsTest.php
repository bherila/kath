<?php

namespace Tests\Feature;

use App\Analytics\DailyEstimate;
use App\Http\Middleware\CountPageViews;
use App\Models\DailyPageView;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const NAV = ['Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'document'];

    private const BROWSER = '543210ab-1234-4abc-babc-123456789abc';

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2027, 2, 10)->setTime(15, 0));
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
    }

    public function test_public_views_use_stable_ids_and_exclude_drafts_redirects_bots_and_editors(): void
    {
        $post = Post::factory()->create();
        $page = Post::factory()->create(['page_path' => '/packing']);
        $draft = Post::factory()->draft()->create();
        $this->get('/', self::NAV)->assertOk()->assertSee('data-privacy-choices')
            ->assertSee("const prefix = '".CountPageViews::COOKIE."=';", false)
            ->assertCookieMissing(CountPageViews::COOKIE);
        foreach (['/blog', '/contact', '/backpacking?page=2', '/packing', $post->publicPath().'?secret=private'] as $path) {
            $this->get($path, self::NAV)->assertOk();
        }
        $page->forceFill(['page_path' => '/gear'])->save();
        $this->get('/packing', self::NAV)->assertRedirect('/gear');
        $this->get('/gear', self::NAV)->assertOk();
        $this->get('/sitemap.xml', self::NAV)->assertOk();
        $this->get($draft->publicPath(), self::NAV)->assertNotFound();
        $this->get('/missing', self::NAV)->assertNotFound();
        $this->get('/blog');
        $this->head('/blog', self::NAV);
        $this->get('/blog', self::NAV + ['User-Agent' => 'SomeBot']);
        $this->get('/blog', self::NAV + ['Sec-Purpose' => 'prefetch']);
        $this->get('/blog', ['Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'iframe']);
        $this->get($post->publicPath().'?draft=1', self::NAV);
        $this->actingAs($this->editor);
        $this->get($post->publicPath(), self::NAV)->assertOk();
        $this->get($draft->publicPath().'?draft', self::NAV)->assertOk();
        $this->get('/admin/posts', self::NAV)->assertOk();
        $this->assertEqualsCanonicalizing(['site', 'home', 'blog.index', 'contact', 'category:backpacking', 'post:'.$post->id, 'page:'.$page->id], DailyPageView::pluck('subject')->all());
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'site', 'views' => 7, 'registers' => null]);
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'page:'.$page->id, 'views' => 2]);
    }

    public function test_a_published_homepage_is_reported_as_the_page(): void
    {
        $page = Post::factory()->create(['page_path' => '/']);
        $this->get('/', self::NAV)->assertOk();
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'page:'.$page->id, 'views' => 1]);
        $this->assertDatabaseMissing('daily_page_views', ['subject' => 'home']);
    }

    public function test_browsers_are_estimated_separately_for_each_day_and_article_and_signals_override_consent(): void
    {
        $one = Post::factory()->create();
        $two = Post::factory()->create();
        $this->withUnencryptedCookie(CountPageViews::COOKIE, self::BROWSER);
        foreach ([$one, $one, $two] as $post) {
            $this->get($post->publicPath(), self::NAV)->assertOk();
        }
        $this->get($one->publicPath(), self::NAV + ['DNT' => '1']);
        $this->get($one->publicPath(), self::NAV + ['Sec-GPC' => '1']);
        $this->withUnencryptedCookie(CountPageViews::COOKIE, 'invalid')->get($one->publicPath(), self::NAV);
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'site', 'views' => 6, 'opted_in_views' => 3, 'browsers' => 1]);
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'post:'.$one->id, 'views' => 5, 'opted_in_views' => 2, 'browsers' => 1]);
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'post:'.$two->id, 'browsers' => 1]);
        $registers = DailyPageView::pluck('registers');
        $this->assertSame(1024, strlen($registers[0]));
        $this->assertStringNotContainsString(self::BROWSER, $registers[0]);
        $this->assertNotSame(DailyEstimate::add(null, '2027-02-10', 'site', self::BROWSER), DailyEstimate::add(null, '2027-02-11', 'site', self::BROWSER));
        $this->travel(1)->day();
        $this->get('/blog', self::NAV);
        $this->assertSame(0, DailyPageView::whereNotNull('registers')->count());
        $this->assertDatabaseHas('daily_page_views', ['day' => '2027-02-10', 'subject' => 'site', 'browsers' => 1]);
        $this->travel(2)->years();
        DailyPageView::discardExpired();
        $this->assertDatabaseCount('daily_page_views', 0);
    }

    public function test_no_browser_is_estimated_while_the_site_offers_no_privacy_choices(): void
    {
        $post = Post::factory()->create();
        $footer = LayoutPart::where('code', 'footer')->sole();
        $footer->forceFill(['published' => [['kind' => 'copyright']]])->save();
        $this->withUnencryptedCookie(CountPageViews::COOKIE, self::BROWSER);
        $this->get($post->publicPath(), self::NAV)->assertOk()->assertDontSee('Privacy choices');
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'site', 'views' => 1, 'opted_in_views' => 0]);

        $choices = LayoutPart::forceCreate(['kind' => 'component', 'name' => 'Choices', 'draft' => [['kind' => 'privacy']], 'published' => [['kind' => 'privacy']]]);
        $this->get($post->publicPath(), self::NAV)->assertOk();
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'site', 'views' => 2, 'opted_in_views' => 0]);

        Post::factory()->create(['page_path' => '/privacy'])->forceFill(['published_parts' => [$choices->id]])->save();
        $this->get($post->publicPath(), self::NAV)->assertOk();
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'site', 'views' => 3, 'opted_in_views' => 1]);
    }

    public function test_reports_are_private_linked_ranked_and_scoped_to_the_chosen_window_and_post(): void
    {
        $post = Post::factory()->create(['title' => 'A mountain']);
        $page = Post::factory()->create(['title' => 'Packing', 'page_path' => '/packing']);
        $another = Post::factory()->create(['title' => 'Another mountain']);
        $detail = route('admin.analytics.show', $post);
        foreach (['/admin/analytics', $detail] as $path) {
            $this->get($path)->assertRedirect();
        }
        $this->actingAs(User::factory()->create());
        foreach (['/admin/analytics', $detail] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->actingAs($this->editor);
        $this->get('/admin/analytics')->assertOk()->assertSee('No views recorded');
        foreach ([$post, $post, $another, $page] as $entry) {
            DailyPageView::record('2027-02-10', DailyPageView::subject($entry), self::BROWSER);
        }
        DailyPageView::record('2027-02-04', 'category:14ers', null);
        DailyPageView::record('2027-02-03', DailyPageView::subject($post), null);
        $this->get('/admin/analytics?days=7', self::NAV)->assertOk()->assertSee('noindex')
            ->assertSeeInOrder(['A mountain', 'Another mountain', 'Packing', '14ers'], false)
            ->assertSee($detail.'?days=7')->assertViewHas('views', 5)->assertViewHas('previous', 1)
            ->assertViewHas('series', fn ($rows) => $rows->count() === 7 && $rows->last()['browsers'] === 1);
        $this->get($detail.'?days=7')->assertOk()->assertSee('A mountain')->assertDontSee('Another mountain')
            ->assertViewHas('views', 2)->assertViewHas('previous', 1);
        $this->get($detail.'?days=90')->assertViewHas('days', 90)->assertViewHas('views', 3);
        $this->get($detail.'?days[]=bad')->assertViewHas('days', 30);
        $this->get('/admin/posts')->assertSee($detail);
        $this->get(route('admin.posts.edit', $post))->assertSee($detail);
        $this->get('/admin/pages')->assertSee(route('admin.analytics.show', $page));
        $this->get(route('admin.analytics.show', $page))->assertOk()->assertViewHas('views', 1);
    }

    public function test_locations_follow_a_page_across_renames_without_splitting_browser_estimates(): void
    {
        $page = Post::factory()->create(['page_path' => '/a']);
        $nav = self::NAV + ['CF-IPCountry' => 'CA', 'X-Reader-City' => 'Montréal'];
        $this->withServerVariables(['REMOTE_ADDR' => '104.16.1.2']);
        $this->get('/a?ignore=private', $nav)->assertOk()->assertSee('country and city');
        $page->forceFill(['page_path' => '/b'])->save();
        $this->withUnencryptedCookie(CountPageViews::COOKIE, self::BROWSER);
        $this->get('/a', $nav)->assertRedirect('/b');
        $this->get('/b', $nav)->assertOk();
        $this->get('/b', $nav + ['Purpose' => 'prefetch']);
        $this->get('/b', $nav + ['Sec-GPC' => '1']);
        $row = DailyPageView::where('subject', 'page:'.$page->id)->sole();
        $this->assertEqualsCanonicalizing(['daily_page_view_id', 'country', 'city', 'views'], Schema::getColumnListing('daily_page_locations'));
        $this->assertEquals(['daily_page_view_id' => $row->id, 'country' => 'CA', 'city' => 'Montréal', 'views' => 3],
            (array) DB::table('daily_page_locations')->sole());
        $this->get('/b', ['X-Reader-City' => 'Québec'] + $nav);
        $this->assertDatabaseCount('daily_page_locations', 2);
        $this->assertSame(1, $row->refresh()->browsers);
        $this->assertSame(2, $row->opted_in_views);
        $this->travel(1)->day();
        $this->get('/b', $nav);
        $this->assertDatabaseCount('daily_page_locations', 3);
        $this->travel(1)->year();
        DailyPageView::discardExpired();
        $this->assertSame(1, DB::table('daily_page_locations')->sole()->views);
    }

    public function test_missing_or_untrusted_locations_do_not_create_arbitrary_rows(): void
    {
        $nav = self::NAV + ['CF-IPCountry' => 'US', 'X-Reader-City' => 'Portland'];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get('/blog', $nav);
        $this->withServerVariables(['REMOTE_ADDR' => '104.16.1.2']);
        $this->get('/blog', self::NAV);
        foreach (['XX', 'T1', 'ZZ', 'foo'] as $code) {
            $this->get('/blog', ['CF-IPCountry' => $code] + $nav);
        }
        $this->assertDatabaseCount('daily_page_locations', 0);
        foreach (['', 'foo@example.test', '192.0.2.1', '<script>', str_repeat('x', 97)] as $city) {
            $this->get('/blog', ['X-Reader-City' => $city] + $nav);
        }
        $this->actingAs($this->editor)->get('/blog', $nav);
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'site', 'views' => 11]);
        $this->assertDatabaseCount('daily_page_locations', 1);
        $this->assertDatabaseHas('daily_page_locations', ['country' => 'US', 'city' => '', 'views' => 5]);
    }

    public function test_restored_client_addresses_require_a_matching_host_bound_edge_marker(): void
    {
        $marker = bin2hex(random_bytes(32));
        $nav = self::NAV + ['CF-IPCountry' => 'CA', 'X-Reader-City' => 'Montréal'];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5']);
        $this->get('/blog', $nav + ['X-Reader-Edge' => $marker])->assertOk();
        config(['proxies.reader_edge_digest' => hash('sha256', Site::current()->primary_host.':'.$marker)]);
        $this->get('/blog', $nav + ['X-Reader-Edge' => str_repeat('b', 64)])->assertOk();
        $this->get('/blog', $nav)->assertOk();
        $this->assertDatabaseCount('daily_page_locations', 0);

        $this->get('/blog', $nav + ['X-Reader-Edge' => $marker])->assertOk()->assertDontSee($marker);
        $this->assertDatabaseHas('daily_page_views', ['subject' => 'blog.index', 'views' => 4]);
        $this->assertDatabaseHas('daily_page_locations', ['country' => 'CA', 'city' => 'Montréal', 'views' => 1]);

        Site::provision('lake.example.test', []);
        $this->get('https://lake.example.test/blog', $nav + ['X-Reader-Edge' => $marker])->assertOk();
        $this->assertDatabaseCount('daily_page_locations', 1);
    }

    public function test_location_rankings_are_private_and_scoped_by_site_page_and_window(): void
    {
        $page = Post::factory()->create(['page_path' => '/news']);
        $detail = route('admin.analytics.show', $page);
        Site::provision('lake.example.test', ['lake']);
        $this->withServerVariables(['REMOTE_ADDR' => '104.16.1.2']);
        $nav = self::NAV + ['CF-IPCountry' => 'US', 'X-Reader-City' => 'Portland'];
        $this->get('https://lake.example.test/blog', ['X-Reader-City' => 'Boston'] + $nav)->assertOk();
        $this->get(config('app.url').'/news', ['X-Reader-City' => 'Seattle'] + $nav)->assertOk();
        $this->travel(7)->days();
        $this->get('/news', $nav)->assertOk();
        $this->get('/news', self::NAV)->assertOk();
        $this->get('/blog', ['CF-IPCountry' => 'GB'] + $nav)->assertOk();
        $this->get('/blog', ['X-Reader-City' => ''] + $nav)->assertOk();
        $this->get($detail)->assertRedirect()->assertDontSee('Portland');
        $this->actingAs($this->editor);
        $this->get('/admin/analytics?days=7')->assertOk()->assertSee('3 of 4 views')->assertSee('2 of 4 views')
            ->assertSee('Portland, US')->assertSee('Portland, GB')->assertDontSee('Seattle')->assertDontSee('Boston');
        $this->get($detail.'?days=7')->assertOk()->assertSee('1 of 2 views')->assertSee('50.0%')
            ->assertSee('Portland, US')->assertDontSee('Portland, GB')->assertDontSee('Seattle');
        $this->get($detail.'?days=30')->assertOk()->assertSee('Seattle')->assertDontSee('Boston');
    }

    public function test_counting_failure_does_not_prevent_reading(): void
    {
        Schema::drop('daily_page_locations');
        Schema::drop('daily_page_views');
        $this->get('/blog', self::NAV)->assertOk();
    }
}
