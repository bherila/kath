<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PageRedirectsTest extends TestCase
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

    private function details(string $path): array
    {
        return ['title' => 'Plan', 'summary' => 'A day out', 'page_path' => $path];
    }

    private function createPage(string $path): Post
    {
        $this->post('/admin/pages', $this->details($path))->assertSessionHasNoErrors();

        return Post::where('page_path', $path)->sole();
    }

    private function move(Post $page, string $path): void
    {
        $this->put('/admin/pages/'.$page->slug, $this->details($path) + ['revision' => $page->refresh()->draft_revision])->assertSessionHasNoErrors();
        $this->assertSame($path, $page->refresh()->draftCopy()->page_path);
        if ($page->isPublished()) {
            $page->publish($this->editor);
        }
    }

    public function test_old_addresses_go_straight_to_the_latest_path_even_after_moving_back(): void
    {
        $page = $this->createPage('/guide');
        $page->publish($this->editor);
        $this->move($page, '/walks/day');
        $this->move($page, '/today');
        $this->get('/admin/posts/'.$page->slug.'/edit')->assertSee('/guide')->assertSee('/walks/day');
        $redirect = $this->get('/guide?draft=1')->assertStatus(301)->assertHeader('Location', '/today');
        $this->assertTrue($redirect->headers->hasCacheControlDirective('no-store'));
        $this->head('/walks/day')->assertStatus(301)->assertHeader('Location', '/today');
        $this->get('/sitemap.xml')->assertSee('/today')->assertDontSee('/guide')->assertDontSee('/walks/day');
        $this->move($page, '/guide');
        $this->get('/guide')->assertOk();
        $this->get('/today')->assertHeader('Location', '/guide');
        $this->get('/walks/day')->assertHeader('Location', '/guide');
    }

    public function test_draft_only_paths_are_released_and_old_links_never_disclose_unpublished_targets(): void
    {
        $page = $this->createPage('/before');
        $this->move($page, '/first');
        $page->publish($this->editor);
        $this->move($page, '/second');
        $this->get('/before')->assertNotFound();
        $this->createPage('/before');
        $page->withdraw();
        $this->move($page, '/never-published');
        $this->move($page, '/third');
        $this->get('/second?draft=1')->assertOk()->assertSee('/third');
        auth()->logout();
        $this->get('/first')->assertNotFound();
        $this->get('/second')->assertNotFound();
        $this->get('/second?draft=1')->assertNotFound();
        $this->actingAs($this->editor);
        $page->publish($this->editor);
        $this->get('/first')->assertHeader('Location', '/third');
        $this->get('/second')->assertHeader('Location', '/third');
        $this->get('/never-published')->assertNotFound();
        $page->withdraw(delete: true);
        $this->get('/first')->assertNotFound();
        $this->createPage('/first');
    }

    public function test_the_migration_reserves_existing_public_addresses_but_never_a_draft_only_name(): void
    {
        $live = $this->createPage('/existing');
        $live->publish($this->editor);
        $draft = $this->createPage('/private');
        $migration = require database_path('migrations/2027_01_02_000000_create_page_addresses.php');
        $migration->down();
        $migration->up();
        (require database_path('migrations/2027_01_10_000000_create_sites.php'))->scopeAddresses();

        $this->move($live, '/new');
        $this->move($draft, '/ready');
        $draft->publish($this->editor);
        $this->get('/existing')->assertHeader('Location', '/new');
        $this->get('/private')->assertNotFound();
    }

    public function test_an_alias_is_reserved_and_application_routes_win(): void
    {
        $page = $this->createPage('/old');
        $page->publish($this->editor);
        $this->move($page, '/new');
        $other = $this->createPage('/other');
        $this->post('/admin/pages', $this->details('/old'))->assertSessionHasErrors('page_path');
        $this->put('/admin/pages/'.$other->slug, $this->details('/old') + ['revision' => 0])->assertSessionHasErrors('page_path');
        $this->assertSame('/other', $other->refresh()->page_path);
        $this->assertDatabaseCount('posts', 2);
        Route::get('/old', fn () => 'Built in');
        $this->get('/old')->assertOk()->assertContent('Built in');
    }

    public function test_moving_through_the_homepage_never_claims_the_site_root_as_an_alias(): void
    {
        $page = $this->createPage('/start');
        $page->publish($this->editor);
        $this->move($page, '/');
        $this->get('/start')->assertHeader('Location', '/');
        $this->move($page, '/away');
        $this->get('/')->assertOk()->assertDontSee('A day out');
        $this->get('/start')->assertHeader('Location', '/away');
        $this->createPage('/');
    }
}
