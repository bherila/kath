<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'editor-1']);
        $this->actingAs($this->editor);
    }

    private function page(string $path, string $title = 'Trail notes'): Post
    {
        $this->post('/admin/pages', ['title' => $title, 'page_path' => $path, 'summary' => 'Short intro'])->assertRedirect();

        return Post::where('page_path', $path)->sole();
    }

    public function test_pages_have_editable_paths_and_never_become_trips(): void
    {
        $page = $this->page('/trips/gear');
        $this->get('/admin/pages')->assertOk()->assertSee('Trail notes');
        $this->get('/admin/posts/'.$page->slug.'/edit')->assertOk()->assertSee('/trips/gear');
        $this->get('/trips/gear?draft=1')->assertSee('Trail notes');
        $this->get('/blog/'.$page->slug)->assertNotFound();
        $page->publish($this->editor);
        $this->put('/admin/pages/'.$page->slug, ['title' => 'Gear', 'summary' => 'Intro', 'page_path' => '/pack', 'id' => 999, 'revision' => 0])->assertRedirect();
        $this->get('/trips/gear')->assertOk()->assertSee('Trail notes');
        $page->publish($this->editor);
        $this->assertSame('/pack', $page->refresh()->page_path);
        $this->get('/trips/gear')->assertStatus(301)->assertHeader('Location', '/pack');
        $this->get('/pack')->assertOk()->assertSee('Gear');
        $this->get('/sitemap.xml')->assertSee('/pack</loc>', false)->assertDontSee('/blog/'.$page->slug);
        $this->get('/blog')->assertDontSee('Gear');
    }

    public function test_home_is_a_page_with_a_fallback_and_drafts_stay_private(): void
    {
        $page = $this->page('/', 'Welcome to my site');
        $this->get('/?draft=1')->assertSee('Welcome to my site');
        $this->get('/')->assertDontSee('Welcome to my site');
        $page->publish($this->editor);
        $this->get('/')->assertOk()->assertSee('Welcome to my site');
        $this->post('/admin/posts/'.$page->slug.'/unpublish')->assertRedirect();
        $this->get('/')->assertOk()->assertDontSee('Welcome to my site');
        auth()->logout();
        $this->get('/?draft=1')->assertDontSee('Welcome to my site');
        $this->get('/admin/pages')->assertRedirect('/login');
    }

    public function test_explicit_routes_registered_later_still_take_priority_over_pages(): void
    {
        $page = $this->page('/later');
        $page->publish($this->editor);
        Route::get('/later', fn () => 'Application route');

        $this->get('/later')->assertOk()->assertContent('Application route');
    }

    public function test_system_paths_and_duplicate_paths_cannot_be_claimed(): void
    {
        $this->page('/gear');
        foreach (['/admin', '/login', '/oauth/callback', '/contact', '/14ers', '/blog/one', '/storage/photo', '/wedding', '/media', '/gear', '//example.test', '/a/../b', '/a?draft=1'] as $path) {
            $this->post('/admin/pages', ['title' => 'Test', 'page_path' => $path, 'summary' => 'Intro'])->assertSessionHasErrors('page_path');
        }
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_only_live_links_block_removal_and_restoring_a_broken_version_cannot_publish(): void
    {
        $target = $this->page('/gear', 'My equipment');
        $target->publish($this->editor);
        $source = $this->page('/about', 'Read me');
        $admin = '/admin/posts/'.$source->slug;
        $targetAdmin = '/admin/posts/'.$target->slug;
        $blocks = [['type' => 'Markdown', 'props' => ['id' => 'x', 'text' => "[Packing](page:{$target->id})"]]];
        $source->saveDraft($blocks, '<a data-page="'.$target->id.'">Packing</a>', 0);
        $this->post($admin.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasNoErrors();
        $version = $source->versions()->sole();
        $source->saveDraft([], '', 1);
        $this->get($targetAdmin.'/edit')->assertSee('Read me')->assertSee($admin.'/editor');
        $this->delete($targetAdmin)->assertSessionHasErrors('links');
        $this->post($targetAdmin.'/unpublish')->assertSessionHasErrors('links');
        $this->get('/gear')->assertOk();
        $this->post($admin.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasNoErrors();
        $source->restore($version, $this->editor);
        $this->delete($targetAdmin)->assertSessionHasNoErrors();
        $this->assertModelMissing($target);
        $this->post($admin.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasErrors('links');
        $this->assertSame('', $source->refresh()->html);
        $this->get($admin.'/edit')->assertSee('Packing');
    }

    public function test_unpublished_target_and_stale_html_block_publication_but_not_saving_or_deletion(): void
    {
        $target = $this->page('/trip');
        $source = Post::factory()->draft()->create();
        $blocks = [['type' => 'Markdown', 'props' => ['id' => 'x', 'text' => "[Target](page:{$target->id})"]]];
        $source->saveDraft($blocks, '<a data-page="'.$target->id.'">Target</a>', 0);
        $this->post('/admin/posts/'.$source->slug.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasErrors('links');
        $target->publish($this->editor);
        $source->saveDraft($blocks, '<p>missing link marker</p>', 1);
        $this->post('/admin/posts/'.$source->slug.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasErrors('links');
        $this->delete('/admin/posts/'.$target->slug)->assertSessionHasNoErrors();
        $this->assertModelMissing($target);
        $this->assertFalse($source->refresh()->isPublished());
    }

    public function test_drafts_can_hold_literal_internal_addresses_but_live_links_need_ids(): void
    {
        $source = $this->page('/about');
        foreach (['/gear', '/blog/hike', 'http://localhost/gear', '../gear'] as $revision => $address) {
            $source->saveDraft([['type' => 'Markdown', 'props' => ['text' => "[See]($address)"]]], '<a href="'.$address.'">See</a>', $revision);
            $this->post('/admin/posts/'.$source->slug.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasErrors('links');
        }
        $source->saveDraft([['type' => 'Markdown', 'props' => ['text' => '[Map](https://example.test) [Top](#top) [Email](mailto:hi@example.test)']]], '<a href="https://example.test">Map</a><a href="#top">Top</a><a href="mailto:hi@example.test">Email</a>', 4);
        $this->post('/admin/posts/'.$source->slug.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasNoErrors();
        $this->get('/about')->assertSee('https://example.test');
    }

    public function test_live_refresh_cannot_drop_a_link_and_a_draft_refresh_cannot_block_deletion(): void
    {
        $target = $this->page('/tools');
        $target->publish($this->editor);
        $source = $this->page('/walks', 'Walks');
        $blocks = [['type' => 'Markdown', 'props' => ['id' => 'x', 'text' => "[**Checklist**](page:{$target->id})"]]];
        $html = '<a data-page="'.$target->id.'"><strong>Checklist</strong></a>';
        $source->saveDraft($blocks, $html, 0);
        $source->publish($this->editor);
        $url = '/admin/posts/'.$source->slug.'/html/'.$source->versions()->sole()->id;
        $this->putJson($url, ['html' => ''])->assertUnprocessable();
        $this->assertSame($html, $source->refresh()->html);
        $this->assertSame(1, $target->incoming()->count());
        $source->withdraw();
        $this->putJson($url, ['html' => $html])->assertOk();
        $this->assertSame(0, $target->incoming()->count());
        $target->withdraw(delete: true);
        $this->post('/admin/posts/'.$source->slug.'/publish', ['revision' => $source->refresh()->draft_revision])->assertSessionHasErrors('links');
    }

    public function test_directory_reserves_its_paths_and_homepage_is_in_the_sitemap_once(): void
    {
        $this->get('/admin/pages/create?home=1')->assertOk()->assertSee('value="/"', false);
        $page = $this->page('/');
        $page->publish($this->editor);
        $this->assertSame(1, substr_count($this->get('/sitemap.xml')->getContent(), '<loc>'.route('home').'</loc>'));
        $this->get('/admin/pages')->assertDontSee('Create homepage');
        $this->get('/admin/posts')->assertSee('/admin/pages')->assertDontSee('Trail notes');
        $this->actingAs(User::factory()->create())->get('/admin/pages')->assertForbidden();
        $this->post('/admin/pages', ['page_path' => '/new'])->assertForbidden();
    }
}
