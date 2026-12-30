<?php

namespace Tests\Feature;

use App\Analytics\DailyEstimate;
use App\Http\Middleware\CountPageViews;
use App\Models\DailyPageView;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_counting_failure_does_not_prevent_reading(): void
    {
        Schema::drop('daily_page_views');
        $this->get('/blog', self::NAV)->assertOk();
    }
}
