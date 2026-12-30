<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OfflineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['one', 'two'], 'bherila-auth.oauth_client.provider' => 'bherila']);
    }

    public function test_only_editor_can_sync_all_pages_and_posts_of_current_site(): void
    {
        $draft = Post::factory()->draft()->create(['title' => 'Private copy']);
        Post::factory()->create(['page_path' => '/info']);
        Site::provision('lake.example.test', ['one'])->run(fn () => Post::factory()->create(['title' => 'Other site']));
        $this->getJson('/admin/offline')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['oauth_subject' => 'one']));
        $index = $this->getJson('/admin/offline')->assertOk()->assertJsonCount(2, 'entries')->assertDontSee('Other site');
        $index->assertJsonStructure(['catalog' => ['targets', 'tripLists' => ['trips']]])
            ->assertJsonPath('entries.0.id', $draft->id);
        $this->getJson($index->json('entries.0.url'))->assertOk()->assertJsonPath('targets', [])->assertJsonPath('tripLists.trips', []);
        $index->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson("/admin/posts/{$draft->slug}/editor")->assertOk()->assertJson([
            'owner' => $index->json('owner'), 'id' => $draft->id, 'title' => 'Private copy', 'revision' => 0,
        ])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_queued_save_cannot_cross_an_account_switch_or_reused_slug(): void
    {
        $draft = Post::factory()->draft()->create();
        $this->actingAs(User::factory()->create(['oauth_subject' => 'one']));
        $owner = $this->getJson('/admin/offline')->assertOk()->json('owner');
        $body = ['owner' => $owner, 'id' => $draft->id, 'revision' => 0, 'blocks' => [], 'html' => ''];
        $other = Post::factory()->draft()->create();
        $this->putJson("/admin/posts/{$other->slug}/draft", $body)->assertForbidden();
        $this->actingAs(User::factory()->create(['oauth_subject' => 'two']));
        $this->putJson("/admin/posts/{$draft->slug}/draft", $body)->assertForbidden();
        $this->assertSame(0, $draft->refresh()->draft_revision);
    }

    public function test_cached_editor_passes_its_http_style_nonce_to_the_canvas(): void
    {
        $response = $this->get('/offline-editor.html')->assertOk();
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertSame(1, preg_match("/style-src [^;]*'nonce-([^']+)'/", $policy, $match));
        $response->assertSee('id="offline-editor" nonce="'.$match[1].'"', false)
            ->assertDontSee('unsafe-inline', false);
    }

    public function test_only_the_reader_shell_allows_local_photo_blobs(): void
    {
        foreach (['/offline.html', '/offline-editor.html', '/'] as $path) {
            $header = (string) $this->get($path)->assertOk()->headers->get('Content-Security-Policy');
            $this->assertSame($path === '/offline.html', (bool) preg_match('/img-src [^;]*blob:/', $header));
            $this->assertDoesNotMatchRegularExpression('/script-src [^;]*blob:/', $header);
        }
    }

    public function test_cacheable_shells_have_no_session_or_content_and_preview_is_never_a_reader_download(): void
    {
        $draft = Post::factory()->draft()->create(['title' => 'Private copy']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'one']));
        foreach (['/offline.html', '/offline-editor.html'] as $path) {
            $this->get($path)->assertOk()->assertHeaderMissing('Set-Cookie')->assertDontSee('Private copy')->assertDontSee('csrf-token');
        }
        $this->get($draft->publicPath().'?draft=1')->assertOk()->assertDontSee('data-offline-public')->assertDontSee('Save for offline');
        $published = Post::factory()->create();
        $this->get($published->publicPath())->assertOk()->assertDontSee('data-offline-public');
        auth()->forgetGuards();
        $this->get($published->publicPath())->assertOk()->assertSee('data-offline-public')->assertSee('Save for offline');
    }
}
