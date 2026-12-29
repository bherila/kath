<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_public_pages_work_before_there_are_any_posts(): void
    {
        foreach (['/', '/blog', '/contact', '/sitemap.xml'] as $path) {
            $this->get($path)->assertOk();
        }
        foreach (array_keys(config('site.categories')) as $category) {
            $this->get("/{$category}")->assertOk();
        }
        $this->get('/not-a-category')->assertNotFound();
    }

    public function test_posts_are_listed_by_trip_date_newest_first(): void
    {
        Post::factory()->create(['title' => 'Middle trip', 'happened_on' => '2026-05-01']);
        Post::factory()->create(['title' => 'Oldest trip', 'happened_on' => '2025-01-01']);
        Post::factory()->create(['title' => 'Newest trip', 'happened_on' => '2026-08-01']);

        foreach (['/', '/blog', '/backpacking'] as $path) {
            $this->get($path)->assertSeeInOrder(['Newest trip', 'Middle trip', 'Oldest trip']);
        }
    }

    public function test_a_post_appears_in_each_of_its_categories_and_no_others(): void
    {
        Post::factory()->create(['title' => 'Two-way trip', 'categories' => ['14ers', 'skiing']]);

        $this->get('/14ers')->assertSee('Two-way trip');
        $this->get('/skiing')->assertSee('Two-way trip');
        $this->get('/backpacking')->assertDontSee('Two-way trip');
    }

    public function test_drafts_are_visible_only_to_editors(): void
    {
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $draft = Post::factory()->draft()->create(['title' => 'Secret trip', 'categories' => ['14ers'],
            'peaks' => [['name' => 'Secret Peak', 'elevation' => 14100]]]);

        foreach (['/', '/blog', '/14ers', '/sitemap.xml'] as $path) {
            $this->get($path)->assertDontSee('Secret')->assertDontSee($draft->slug);
        }
        $this->get("/blog/{$draft->slug}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/blog/{$draft->slug}")->assertNotFound();

        $this->actingAs(User::factory()->create(['oauth_subject' => 'editor-1']))
            ->get("/blog/{$draft->slug}")->assertOk()->assertSee('This is a draft')->assertSee('noindex');
    }

    public function test_the_14ers_page_lists_each_peak_once_highest_first(): void
    {
        $low = ['name' => 'Low Peak', 'elevation' => 13900];
        $high = ['name' => 'High Peak', 'elevation' => 14300];
        $other = ['name' => 'Other Peak', 'elevation' => 14100];
        Post::factory()->create(['categories' => ['14ers'], 'peaks' => [$other, $high, $low]]);
        Post::factory()->create(['categories' => ['14ers'], 'peaks' => [['name' => 'high peak', 'elevation' => 14300]], 'happened_on' => '2025-06-01']);

        $this->get('/14ers')
            ->assertSee('Climbed so far: 2')
            ->assertSeeInOrder(['High Peak', '14,300 ft', 'Jul 4, 2026', 'Jun 1, 2025', 'Other Peak', '14,100 ft'])
            ->assertDontSee('Low Peak');
    }

    public function test_titles_and_descriptions_are_escaped_once(): void
    {
        $post = Post::factory()->create(['title' => 'Snow & "ice" <b>', 'summary' => 'Cold & <i>windy</i>']);

        $this->get("/blog/{$post->slug}")
            ->assertSee('<title>Snow &amp; &quot;ice&quot; &lt;b&gt; · Katherine Herila</title>', false)
            ->assertSee('<meta property="og:title" content="Snow &amp; &quot;ice&quot; &lt;b&gt;">', false)
            ->assertSee('<meta name="description" content="Cold &amp; &lt;i&gt;windy&lt;/i&gt;">', false);
    }

    public function test_the_sitemap_lists_published_posts(): void
    {
        $post = Post::factory()->create();

        $this->get('/sitemap.xml')
            ->assertHeader('Content-Type', 'application/xml')
            ->assertSee("/blog/{$post->slug}</loc>", false);
    }

    public function test_retired_wedding_paths_are_absent_from_the_site(): void
    {
        $this->get('/wedding')->assertNotFound();
        $this->get('/wedding/media/old-link')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('/wedding')->assertSee(route('contact'));
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/wedding');
    }
}
