<?php

namespace Tests\Feature;

use App\Models\DailyPageView;
use App\Models\PageAddresses;
use App\Models\Post;
use App\Models\Site;
use App\Models\SiteMenu;
use App\Models\SiteSettings;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SiteIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['first'], 'bherila-auth.oauth_client.provider' => 'bherila']);
    }

    public function test_unknown_host_stops_before_any_content_or_session_is_sent(): void
    {
        Post::factory()->create(['title' => 'First story']);
        $this->get('https://unknown.example.test/')->assertNotFound()->assertDontSee('First story')->assertHeaderMissing('Set-Cookie');
        $this->get('https://unknown.example.test/admin/posts')->assertNotFound()->assertHeaderMissing('Set-Cookie');
        $this->get('http://localhost:4545/blog')->assertNotFound();
    }

    public function test_exact_hosts_and_aliases_only_redirect_public_reads_to_verified_primary(): void
    {
        $site = Site::provision('Lake.Example.TEST.', ['lake'], ['www.lake.example.test']);
        $site->run(function (): void {
            $page = Post::factory()->create(['title' => 'Lake report', 'page_path' => '/old']);
            $page->saveDetails(['page_path' => '/new'], 0);
            $page->publish(User::factory()->create());
        });
        $this->get('https://www.lake.example.test/old')->assertStatus(301)->assertHeader('Location', 'https://lake.example.test/new');
        $this->get('https://www.lake.example.test/new?draft=1')->assertNotFound();
        $this->get('https://www.lake.example.test/admin/posts')->assertNotFound();
        $this->get('https://www.lake.example.test/oauth/callback')->assertNotFound();
        $this->post('https://www.lake.example.test/admin/posts')->assertNotFound();
        $this->get('https://a.lake.example.test/')->assertNotFound();
        $this->get('https://lake.example.test/new')->assertOk()->assertSee('Lake report');
        DB::table('site_domains')->where('host', 'www.lake.example.test')->update(['verified_at' => null]);
        $this->get('https://www.lake.example.test/new')->assertNotFound();
        $site->update(['enabled' => false]);
        $this->get('https://lake.example.test/new')->assertNotFound();
    }

    public function test_duplicate_paths_and_slugs_are_independent_across_sites(): void
    {
        $first = Post::factory()->create(['slug' => 'shared', 'title' => 'River report', 'page_path' => '/news']);
        $second = Site::provision('lake.example.test', ['lake']);
        $second->run(function () use ($first): void {
            $page = Post::factory()->create(['slug' => 'shared', 'title' => 'Lake report', 'page_path' => '/news']);
            $this->assertNotEquals($first->site_id, $page->site_id);
            $this->assertNull(Post::find($first->id));
            $page->saveDetails(['page_path' => '/updates'], 0);
            $page->publish(User::factory()->create());
            $this->assertSame('/updates', PageAddresses::destination('/news'));
            $this->assertSame('https://lake.example.test/blog', route('blog.index'));
        });
        $this->assertNull(PageAddresses::destination('/news'));
        $this->get('http://localhost/news')->assertOk()->assertSee('River report')->assertDontSee('Lake report');
        $this->get('https://lake.example.test/news')->assertRedirect('/updates');
        $this->get('https://lake.example.test/sitemap.xml')->assertSee('https://lake.example.test/updates')->assertDontSee('localhost');
        $this->get('http://localhost/updates')->assertNotFound();
    }

    public function test_shared_identity_only_has_site_specific_access_and_settings(): void
    {
        $first = User::factory()->create(['oauth_subject' => 'first']);
        $lake = Site::provision('lake.example.test', ['second']);
        $this->actingAs($first)->get('http://localhost/admin/posts')->assertOk();
        $this->get('https://lake.example.test/admin/posts')->assertForbidden();
        $this->post('https://lake.example.test/admin/posts', ['site_id' => 1])->assertForbidden();
        $lake->update(['editors' => ['first']]);
        $this->get('https://lake.example.test/admin/posts')->assertOk();
        $lake->update(['editors' => []]);
        $this->post('https://lake.example.test/admin/posts', [])->assertForbidden();
        $this->get('http://localhost/admin/posts')->assertOk();
        $default = SiteSettings::read()['name'];
        $lake->run(function (): void {
            SiteMenu::publish(['header' => [['label' => 'Lake', 'target' => 'home']], 'footer' => []], 0);
            $this->assertSame('Lake', SiteMenu::visible()['header'][0]['label']);
            $this->assertSame('lake.example.test', SiteSettings::read()['name']);
        });
        $this->assertSame($default, SiteSettings::read()['name']);
        $this->assertNotSame('Lake', SiteMenu::visible()['header'][0]['label']);
    }

    public function test_wrong_site_url_and_picker_cannot_retrieve_uploads(): void
    {
        Storage::fake('uploads');
        $editor = User::factory()->create(['oauth_subject' => 'first']);
        $file = Upload::storeFile(UploadedFile::fake()->create('river.pdf'), $editor);
        $this->assertStringStartsWith('sites/1/files/', $file->filePath());
        Storage::disk('uploads')->assertExists($file->filePath());
        Site::provision('lake.example.test', ['first']);
        $this->actingAs($editor)->get('https://lake.example.test/admin/media/pick?kind=file')->assertOk()->assertJsonCount(0, 'items');
        $this->get('https://lake.example.test/files/'.$file->key)->assertNotFound();
        $this->get('https://lake.example.test/admin/media/'.$file->id)->assertNotFound();
    }

    public function test_raw_html_cannot_attach_a_foreign_upload_or_track_variant_even_on_draft_save(): void
    {
        $site = Site::provision('lake.example.test', []);
        $foreign = $site->run(fn () => Upload::create(['key' => str_repeat('x', 20), 'kind' => 'photo', 'name' => 'photo.webp', 'size' => 3]));
        $variant = str_repeat('h', 20);
        $site->run(fn () => Upload::create(['key' => str_repeat('y', 20), 'kind' => 'track', 'name' => 'ridge.gpx', 'size' => 3, 'track' => ['hidden' => ['key' => $variant], 'whole' => null]]));
        $post = Post::factory()->draft()->create();
        foreach (['<img src="/media/'.$foreign->key.'/480.webp">', '<div data-track="'.$variant.'"></div>'] as $html) {
            try {
                $post->saveDraft([], $html, 0);
                $this->fail('An upload from another site was accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('media', $e->errors());
            }
        }
        $this->assertSame(0, $post->refresh()->draft_revision);
    }

    public function test_database_refuses_cross_site_links_even_outside_models(): void
    {
        $first = Post::factory()->create();
        $site = Site::provision('lake.example.test', []);
        $second = $site->run(fn () => Post::factory()->create());
        $this->expectException(QueryException::class);
        DB::table('published_page_links')->insert(['site_id' => 1, 'source_id' => $first->id, 'target_id' => $second->id]);
    }

    public function test_two_sites_count_independently_and_restore_context_on_failure(): void
    {
        $site = Site::provision('lake.example.test', []);
        DailyPageView::record('2027-01-01', 'home', null);
        try {
            $site->run(function (): void {
                DailyPageView::record('2027-01-01', 'home', null);
                throw new \RuntimeException('interrupted');
            });
        } catch (\RuntimeException $error) {
            $this->assertSame('interrupted', $error->getMessage());
        }
        $this->assertSame(1, Site::currentId());
        $this->assertSame(1, DailyPageView::where('subject', 'home')->value('views'));
        $this->assertSame(2, DB::table('daily_page_views')->where('subject', 'home')->count());
        $this->artisan('release:verify')->assertSuccessful();
        DB::table('site_settings')->where('site_id', $site->id)->delete();
        $this->artisan('release:verify')->assertFailed();
    }
}
