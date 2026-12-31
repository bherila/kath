<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
    }

    public function test_editing_menu_is_private_and_marks_the_section_even_on_shared_detail_routes(): void
    {
        $page = Post::factory()->create(['title' => 'Packing', 'page_path' => '/packing']);
        $page->saveDraft([['type' => 'Markdown', 'props' => ['id' => 'm', 'text' => 'Hi']]], '<p>Hi</p>', 0);
        $page->publish($this->editor);
        $version = $page->versions()->firstOrFail();
        Post::factory()->create(['title' => 'Camping']);
        $this->get('/')->assertDontSee('aria-label="Editing"', false);
        $this->actingAs(User::factory()->create())->get('/admin/posts')->assertForbidden()->assertDontSee('aria-label="Editing"', false);
        $this->actingAs($this->editor);
        $this->get('/packing')->assertDontSee('aria-label="Editing"', false)->assertSee('Edit posts');
        $this->get('/admin/posts/packing/editor')->assertOk()->assertDontSee('aria-label="Editing"', false);
        foreach ([
            'Posts' => ['posts', 'posts/create', 'posts/camping/edit', 'refresh'],
            'Pages' => ['pages', 'pages/create', 'posts/'.$page->slug.'/edit', 'posts/packing/versions/'.$version->id],
        ] as $section => $paths) {
            foreach ($paths as $path) {
                $response = $this->get('/admin/'.$path)->assertOk()->assertSee('View site')->assertSee('Sign out');
                $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
                $current = $document->querySelectorAll('.ui-sidebar nav[aria-label="Editing"] [aria-current="page"]');
                $this->assertCount(1, $current, $path);
                $this->assertSame($section, trim($current->item(0)->textContent));
            }
        }
    }

    public function test_each_site_tool_marks_only_its_own_navigation_link(): void
    {
        $this->actingAs($this->editor);
        foreach (['menus', 'media', 'settings', 'health', 'analytics'] as $key) {
            $response = $this->get('/admin/'.$key)->assertOk();
            $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
            $current = $document->querySelectorAll('.ui-sidebar nav[aria-label="Editing"] [aria-current="page"]');
            $this->assertCount(1, $current);
            $this->assertSame(route('admin.'.$key.'.index'), $current->item(0)->getAttribute('href'));
        }
    }

    public function test_settings_pages_and_the_health_count_have_their_own_links(): void
    {
        $this->actingAs($this->editor);
        foreach (['general' => 'name="tagline"', 'colors' => 'name="palette"', 'categories' => 'categories[0][slug]', 'social' => 'Add social link', 'sharing' => 'name="title_format"'] as $page => $field) {
            $url = $page === 'general' ? route('admin.settings.index') : route('admin.settings.show', $page);
            $response = $this->get($url)->assertOk()->assertSee($field, false)->assertDontSee('to look at');
            $current = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8')->querySelectorAll('.ui-sidebar [aria-current="page"]');
            $this->assertCount(1, $current);
            $this->assertSame($url, $current->item(0)->getAttribute('href'));
        }
        $this->get('/admin/settings/editors')->assertNotFound();

        Post::factory()->create(['page_path' => '/alone', 'title' => 'Alone']);
        $count = count($this->get('/admin/health')->assertOk()->viewData('open'));
        $this->assertGreaterThan(0, $count);
        $this->get('/admin/posts')->assertSee($count.'<span class="ui-sr-only"> to look at</span>', false);
    }

    public function test_list_filters_match_publication_state_for_both_content_types(): void
    {
        $this->actingAs($this->editor);
        foreach (['posts', 'pages'] as $kind) {
            foreach ([
                'Hidden' => [null, 2, 1],
                'Revised' => [now(), 3, 2],
                'Legacy' => [now(), 1, null],
                'Current' => [now(), 3, 3],
                'Original' => [now(), 0, null],
            ] as $title => [$published, $draft, $live]) {
                Post::factory()->create([
                    'title' => $title.' '.$kind, 'page_path' => $kind === 'pages' ? '/'.strtolower($title) : null,
                    'published_at' => $published, 'draft_revision' => $draft, 'published_revision' => $live,
                ]);
            }
        }
        foreach (['posts', 'pages'] as $kind) {
            $url = '/admin/'.$kind;
            $this->get($url)->assertOk()->assertSee('Unpublished changes')->assertSee('Published')->assertSee('Hidden '.$kind)
                ->assertDontSee('Hidden '.($kind === 'pages' ? 'posts' : 'pages'));
            $this->get($url.'?filter=drafts')->assertSee('Hidden '.$kind)->assertDontSee('Revised '.$kind)->assertDontSee('Current '.$kind);
            $this->get($url.'?filter=changes')->assertSee('Revised '.$kind)->assertSee('Legacy '.$kind)
                ->assertDontSee('Hidden '.$kind)->assertDontSee('Current '.$kind)->assertDontSee('Original '.$kind);
            $this->get($url.'?filter=changes&q=rev')->assertSee('Revised '.$kind)->assertDontSee('Legacy '.$kind);
        }
    }

    public function test_search_treats_wildcards_literally_and_respects_the_homepage_and_page_boundaries(): void
    {
        $this->actingAs($this->editor);
        Post::factory()->create(['page_path' => '/', 'title' => 'Front page']);
        Post::factory()->create(['page_path' => '/guides/pack', 'title' => 'Walk 50%']);
        Post::factory()->create(['title' => 'Walk 500', 'slug' => 'guides-pack']);
        $this->get('/admin/pages?q=%2Fguides')->assertSee('Walk 50%')->assertDontSee('Front page')->assertDontSee('Create homepage');
        $this->get('/admin/pages?q=%25')->assertSee('Walk 50%')->assertDontSee('Front page');
        $this->get('/admin/posts?q=%25')->assertSee('No matching posts')->assertDontSee('Walk 500')->assertSee('Clear filters');
        $this->get('/admin/posts?q=%2Fblog%2Fguides-pack')->assertSee('Walk 500');
        $this->get('/admin/posts?q=guides-pack')->assertSee('Walk 500')->assertDontSee('Walk 50%');
        $this->get('/admin/posts?q[]=x&filter[]=drafts')->assertOk();
    }

    public function test_pagination_preserves_only_the_search_and_filter_and_skips_body_columns(): void
    {
        $this->actingAs($this->editor);
        Post::factory()->draft()->count(51)->sequence(fn ($sequence) => ['title' => 'Forest '.$sequence->index])->create();
        $response = $this->get('/admin/posts?q=Forest&filter=drafts&noise=drop')->assertOk();
        $response->assertSee('Older posts');
        $url = $response->viewData('entries')->nextPageUrl();
        $this->assertStringContainsString('q=Forest', $url);
        $this->assertStringContainsString('filter=drafts', $url);
        $this->assertStringNotContainsString('noise=', $url);
        $this->assertArrayNotHasKey('draft', $response->viewData('entries')->first()->getAttributes());
        $this->get($url)->assertSee('Forest 0')->assertDontSee('Forest 50');
    }

    public function test_a_missing_post_is_not_found(): void
    {
        $this->actingAs($this->editor);
        foreach (['edit', 'editor', 'review'] as $screen) {
            $this->get('/admin/posts/no-such-post/'.$screen)->assertNotFound()->assertSee('Page not found');
        }
    }
}
