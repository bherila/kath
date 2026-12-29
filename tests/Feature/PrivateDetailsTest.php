<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivateDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private const TRIP = [
        'title' => 'Winter camp',
        'summary' => 'Snow shelters',
        'happened_on' => '2026-12-01',
        'categories' => ['14ers'],
        'peaks_text' => 'North peak, 14,010',
    ];

    private const PAGE = ['title' => 'New guide', 'summary' => 'New summary', 'page_path' => '/winter'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->actingAs($this->editor);
    }

    private function page(): Post
    {
        return Post::factory()->create(['title' => 'Guide', 'page_path' => '/guide', 'categories' => []]);
    }

    public function test_trip_details_are_private_even_in_lists_categories_and_sitemap_until_reviewed(): void
    {
        $trip = Post::factory()->create(['title' => 'Summer camp']);
        $url = '/admin/posts/summer-camp';
        $before = $this->get('/sitemap.xml')->getContent();
        $this->travel(2)->days();
        $this->put($url, self::TRIP + ['revision' => 0])->assertSessionHasNoErrors();
        $this->assertSame('Summer camp', $trip->refresh()->title);
        $this->assertTrue($trip->hasUnpublishedChanges());
        $this->get($url.'/edit')->assertSee('Winter camp')->assertSee('Summer camp');
        $this->get($url.'/review')->assertOk()->assertSee('Winter camp')->assertSee('Summer camp')->assertSee('14,010');
        $this->get('/blog/summer-camp?draft=1')->assertSee('Winter camp')->assertSee('Snow shelters')->assertSee('North peak');
        $this->get($url.'/editor')->assertSee('Winter camp');
        auth()->logout();
        foreach (['/', '/blog', '/14ers', '/blog/summer-camp', '/blog/summer-camp?draft=1'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('Winter camp')->assertDontSee('Snow shelters')->assertDontSee('North peak');
        }
        $this->get('/sitemap.xml')->assertContent($before);
        $this->get($url.'/review')->assertRedirect('/login');
        $this->actingAs($this->editor)->post($url.'/publish', ['revision' => 1])->assertSessionHasNoErrors();
        $this->get('/blog/summer-camp')->assertSee('Winter camp')->assertSee('Snow shelters');
        $this->get('/14ers')->assertSee('North peak');
        $this->get('/backpacking')->assertDontSee('Winter camp');
        $this->assertFalse($trip->refresh()->hasUnpublishedChanges());
    }

    public function test_a_draft_path_is_private_and_a_conflict_rolls_back_publication(): void
    {
        $page = $this->page();
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 0])->assertSessionHasNoErrors();
        $this->get('/guide')->assertSee('Guide')->assertDontSee('New guide');
        $this->get('/guide?draft=1')->assertSee('New guide')->assertSee('/winter');
        $this->get('/winter')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/winter');
        $this->get('/admin/posts/guide/review')->assertSee('/guide')->assertSee('/winter');
        $other = Post::factory()->create(['page_path' => '/winter']);
        $this->post('/admin/posts/guide/publish', ['revision' => 1])->assertSessionHasErrors('page_path');
        $this->assertSame('/guide', $page->refresh()->page_path);
        $this->assertSame(0, $page->versions()->count());
        $other->withdraw(delete: true);
        $this->post('/admin/posts/guide/publish', ['revision' => 1])->assertSessionHasNoErrors();
        $this->get('/guide')->assertStatus(301)->assertHeader('Location', '/winter');
        $this->get('/winter')->assertSee('New guide');
        $this->get('/sitemap.xml')->assertSee('/winter')->assertDontSee('/guide');
    }

    public function test_two_tabs_cannot_publish_or_overwrite_an_unseen_revision(): void
    {
        $post = Post::factory()->create(['title' => 'Camp']);
        $url = '/admin/posts/camp';
        $this->put($url, self::TRIP)->assertSessionHasErrors('revision');
        $this->post($url.'/publish')->assertSessionHasErrors('revision');
        $this->put($url, self::TRIP + ['revision' => 0])->assertSessionHasNoErrors();
        $this->put($url, ['title' => 'Other camp', 'revision' => 0] + self::TRIP)
            ->assertConflict()->assertSee('Winter camp')->assertSee('Other camp')->assertSee('Keep mine');
        $this->putJson($url.'/draft', ['revision' => 0, 'html' => '', 'blocks' => []])->assertConflict();
        $this->put($url, ['title' => 'Other camp', 'revision' => 1, 'summary' => 'Another intro', 'keep_saved' => ['title']] + self::TRIP)
            ->assertSessionHasNoErrors();
        $this->post($url.'/publish', ['revision' => 1])->assertSessionHasErrors('revision');
        $this->assertSame('Camp', $post->refresh()->title);
        $this->get('/blog/camp?draft=1')->assertSee('Winter camp')->assertSee('Another intro');
        $this->post($url.'/publish', ['revision' => 2])->assertSessionHasNoErrors();
        $this->get('/blog/camp')->assertSee('Winter camp')->assertSee('Another intro');
    }

    public function test_restoring_a_snapshot_preserves_a_metadata_only_draft_and_keeps_live_routes_unchanged(): void
    {
        $page = $this->page();
        $url = '/admin/posts/guide';
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 0]);
        $this->post($url.'/publish', ['revision' => 1])->assertSessionHasNoErrors();
        $old = $page->versions()->get()->last();
        $this->put('/admin/pages/guide', ['title' => 'Still writing', 'revision' => 1] + self::PAGE);
        $version = $url.'/versions/'.$old->id;
        $this->get($version)->assertOk()->assertSee('Restore to draft')->assertSee('/guide');
        $this->post($version.'/restore', ['revision' => 1])->assertSessionHasErrors('revision');
        $this->post($version.'/restore', ['revision' => 2])->assertSessionHasNoErrors();
        $this->get('/winter')->assertSee('New guide');
        $this->get('/winter?draft=1')->assertSee('Guide')->assertDontSee('New guide');
        $this->assertSame('Still writing', $page->versions()->where('published', false)->sole()->details['title']);
        $this->post($url.'/publish', ['revision' => 3])->assertSessionHasNoErrors();
        $this->get('/winter')->assertHeader('Location', '/guide');
    }

    public function test_restoring_a_former_homepage_offers_an_alternative_when_the_root_is_taken(): void
    {
        $page = Post::factory()->draft()->create(['title' => 'Start', 'page_path' => '/']);
        $page->publish($this->editor);
        $version = '/admin/posts/start/versions/'.$page->versions()->sole()->id;
        $this->put('/admin/pages/start', self::PAGE + ['revision' => 0]);
        $this->post('/admin/posts/start/publish', ['revision' => 1])->assertSessionHasNoErrors();
        Post::factory()->create(['title' => 'Other homepage', 'page_path' => '/']);
        $this->get($version)->assertSee('Address taken')->assertSee('/winter');
        $this->post($version.'/restore', ['revision' => 1])->assertSessionHasErrors('page_path');
        $this->post($version.'/restore', ['revision' => 1, 'page_path' => '/spare'])->assertSessionHasNoErrors();
        $this->get('/winter?draft=1')->assertSee('/spare')->assertSee('Start');
        $this->get('/')->assertSee('Other homepage');
        $this->get('/winter')->assertSee('New guide');
    }

    public function test_discard_restores_details_and_blocks_together_and_prevents_stale_autosaves(): void
    {
        $post = Post::factory()->draft()->create(['title' => 'Camp']);
        $blocks = [['type' => 'Markdown', 'props' => ['id' => 'm', 'text' => 'Original']]];
        $post->saveDraft($blocks, '<p>Original</p>', 0);
        $post->publish($this->editor);
        $this->put('/admin/posts/camp', self::TRIP + ['revision' => 1]);
        $this->putJson('/admin/posts/camp/draft', ['revision' => 1, 'blocks' => $blocks, 'html' => '<p>Original</p>'])->assertConflict();
        $post->saveDraft([], '', 2);
        $this->post('/admin/posts/camp/discard', ['revision' => 2])->assertSessionHasErrors('revision');
        $this->post('/admin/posts/camp/discard', ['revision' => 3])->assertSessionHasNoErrors();
        $this->assertFalse($post->refresh()->hasUnpublishedChanges());
        $this->assertSame($blocks, $post->draft);
        $this->assertSame('Camp', $post->draftCopy()->title);
        $this->assertSame('Winter camp', $post->versions()->where('published', false)->sole()->details['title']);
        $this->assertNull($post->saveDraft([], '', 3));
    }

    public function test_legacy_content_only_versions_explicitly_keep_the_current_draft_details(): void
    {
        $page = $this->page();
        $version = $page->versions()->create(['published' => false, 'blocks' => [], 'html' => '']);
        $url = '/admin/posts/guide/versions/'.$version->id;
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 0]);
        $this->get($url)->assertSee('saved only the content')->assertSee('New guide');
        $this->post($url.'/restore', ['revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame('/winter', $page->refresh()->draftCopy()->page_path);
        $this->get('/guide')->assertDontSee('New guide');
    }

    public function test_stale_publish_after_withdrawal_cannot_reopen_a_page(): void
    {
        $post = $this->page();
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 0]);
        $post->withdraw();
        $this->post('/admin/posts/guide/publish', ['revision' => 1])->assertSessionHasErrors('revision');
        $this->assertNull($post->refresh()->published_at);
        $this->assertSame('/winter', $post->draftCopy()->page_path);
    }

    public function test_related_posts_follow_the_draft_category_only_in_preview(): void
    {
        $post = Post::factory()->draft()->create(['title' => 'Camp', 'categories' => ['skiing']]);
        Post::factory()->create(['title' => 'Glacier tour', 'categories' => ['skiing']]);
        Post::factory()->create(['title' => 'Mountain hike', 'categories' => ['14ers']]);
        $post->saveDraft([['type' => 'RelatedPosts', 'props' => ['id' => 'r', 'heading' => 'Related', 'limit' => '4']]], '<div data-trip-list="r"></div>', 0);
        $post->publish($this->editor);
        $this->put('/admin/posts/camp', self::TRIP + ['revision' => 1]);
        $this->get('/blog/camp?draft=1')->assertSee('Mountain hike')->assertDontSee('Glacier tour');
        $this->get('/blog/camp')->assertSee('Glacier tour')->assertDontSee('Mountain hike');
        $this->get('/admin/posts?q=winter')->assertSee('Winter camp')->assertDontSee('Mountain hike');
        $this->post('/admin/posts/camp/publish', ['revision' => 2])->assertSessionHasNoErrors();
        $this->get('/blog/camp')->assertSee('Mountain hike')->assertDontSee('Glacier tour');
    }

    public function test_failed_link_validation_preserves_live_details_and_history(): void
    {
        $page = $this->page();
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 0]);
        $page->saveDraft([['type' => 'Markdown', 'props' => ['id' => 'm', 'text' => '[Lost](page:999)']]], '<a data-page="999">Lost</a>', 1);
        $this->post('/admin/posts/guide/publish', ['revision' => 2])->assertSessionHasErrors('links');
        $this->assertSame('/guide', $page->refresh()->page_path);
        $this->assertSame('New guide', $page->draftCopy()->title);
        $this->assertSame(0, $page->versions()->count());
        $this->assertDatabaseMissing('page_addresses', ['path' => '/winter']);
    }

    public function test_migration_reverts_without_touching_existing_live_data(): void
    {
        $page = $this->page();
        $migration = require database_path('migrations/2027_01_03_000000_version_post_details.php');
        $migration->down();
        $this->assertDatabaseHas('posts', ['id' => $page->id, 'title' => 'Guide', 'page_path' => '/guide']);
        $migration->up();
        $this->assertSame($page->details(), $page->refresh()->draftCopy()->details());
        $this->assertFalse($page->hasUnpublishedChanges());
    }

    public function test_an_existing_publication_with_no_draft_keeps_its_content_when_only_details_change(): void
    {
        $page = $this->page();
        $page->forceFill(['html' => '<p>Legacy story</p>'])->save();
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 0])->assertSessionHasNoErrors();
        $this->get('/guide?draft=1')->assertSee('Legacy story');
        $this->post('/admin/posts/guide/publish', ['revision' => 1])->assertSessionHasNoErrors();
        $page->refresh();
        $page->refreshVersionHtml($page->versions()->firstOrFail(), '');
        $this->assertTrue($page->refreshDraftHtml('', 1));
        $this->get('/winter')->assertSee('Legacy story')->assertSee('New guide');
        $this->get('/winter?draft=1')->assertSee('Legacy story');
    }

    public function test_unpublishing_an_existing_entry_before_the_first_edit_preserves_its_previous_details(): void
    {
        $page = $this->page();
        $page->withdraw();
        $this->put('/admin/pages/guide', self::PAGE + ['revision' => 1])->assertSessionHasNoErrors();
        $this->post('/admin/posts/guide/publish', ['revision' => 2])->assertSessionHasNoErrors();
        $this->assertSame('Guide', $page->versions()->get()->last()->details['title']);
    }
}
