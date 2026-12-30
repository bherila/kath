<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('uploads');
        Http::preventStrayRequests();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila',
            'app.url' => 'https://example.test', 'services.cloudflare.zone' => str_repeat('b', 32), 'services.cloudflare.token' => 'test']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->actingAs($this->editor);
    }

    private function photo(): Upload
    {
        return Upload::storePhoto(UploadedFile::fake()->image('Ridge.jpg', 600, 300), $this->editor);
    }

    private function gallery(Upload $photo): array
    {
        return [['type' => 'Box', 'props' => ['content' => [
            ['type' => 'Gallery', 'props' => ['photos' => [['photo' => $photo->forBlock()]]]],
        ]]]];
    }

    public function test_library_picker_and_removal_require_an_editor(): void
    {
        $photo = $this->photo();
        $this->actingAs(User::factory()->create());
        foreach (['', '/pick?kind=photo', '/'.$photo->id] as $path) {
            $this->get('/admin/media'.$path)->assertForbidden();
        }
        $this->delete('/admin/media/'.$photo->id, ['confirm' => '1'])->assertForbidden();
        $this->post('/admin/media/'.$photo->id.'/retry')->assertForbidden();
        $this->get('/admin/media/'.$photo->id.'/track')->assertForbidden();
        $this->assertModelExists($photo);
    }

    public function test_search_filter_and_picker_reuse_the_existing_copy(): void
    {
        $photo = $this->photo();
        $file = Upload::storeFile(UploadedFile::fake()->create('Trip.pdf'), $this->editor);
        Post::factory()->draft()->create(['draft' => $this->gallery($photo)]);
        $this->get('/admin/media?kind=photo')->assertOk()->assertSee('Ridge.jpg')->assertDontSee('Trip.pdf');
        $this->get('/admin/media?q=Trip')->assertSee('Trip.pdf')->assertDontSee('Ridge.jpg');
        $this->get('/admin/media?unused=1')->assertSee('Trip.pdf')->assertDontSee('Ridge.jpg');
        $this->getJson('/admin/media/pick?kind=photo&q=Ridge')->assertExactJson([
            'items' => [['name' => 'Ridge.jpg', 'block' => $photo->forBlock()]], 'more' => false,
        ]);
        $this->getJson('/admin/media/pick?kind=file')->assertJsonPath('items.0.block.key', $file->key);
        $this->delete('/admin/media/'.$photo->id, ['confirm' => '1'])->assertSessionHasErrors('media');
        $this->assertSame(2, Upload::count());
    }

    public function test_a_publish_between_confirmation_and_delete_protects_live_and_nested_draft_uses(): void
    {
        $photo = $this->photo();
        $url = '/admin/media/'.$photo->id;
        $this->get($url)->assertSee('Delete permanently');
        $post = Post::factory()->draft()->create();
        $post->saveDraft($this->gallery($photo), '<p>Gallery</p>', 0);
        $post->publish($this->editor);
        $post->saveDraft([], '', 1);
        $draft = Post::factory()->draft()->create(['draft' => $this->gallery($photo)]);
        $this->get($url)->assertSee('Live')->assertSee($post->title)->assertSee($draft->title)
            ->assertSee(route('admin.posts.editor', $draft))->assertDontSee('Delete permanently');
        $this->delete($url, ['confirm' => '1', 'history' => '1'])->assertSessionHasErrors('media');
        $draft->delete();
        $this->delete($url, ['confirm' => '1', 'history' => '1'])->assertSessionHasErrors('media');
        $this->assertSame(1, Upload::count());
        Storage::disk('uploads')->assertExists(Upload::photoPath($photo->key, 480));
    }

    public function test_history_needs_separate_confirmation_and_stale_saves_cannot_restore_deleted_media(): void
    {
        $photo = $this->photo();
        $url = '/admin/media/'.$photo->id;
        $post = Post::factory()->draft()->create();
        $version = $post->versions()->create(['published' => false, 'blocks' => $this->gallery($photo), 'html' => '<p>Gallery</p>']);
        $this->get('/admin/media?unused=1')->assertDontSee('Ridge.jpg');
        $this->get($url)->assertSee(route('admin.posts.versions.show', [$post, $version]))->assertSee('Earlier version');
        $this->delete($url)->assertSessionHasErrors('confirm');
        $this->delete($url, ['confirm' => '1'])->assertSessionHasErrors('history');
        Http::fake(['*' => Http::response(['success' => true])]);
        $this->delete($url, ['confirm' => '1', 'history' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        Http::assertSent(fn (Request $request): bool => $request['files'] === [
            "https://example.test/media/{$photo->key}/480.webp", "https://example.test/media/{$photo->key}/600.webp",
        ]);
        $this->post(route('admin.posts.versions.restore', [$post, $version]), ['revision' => 0])->assertSessionHasErrors('media');
        $this->expectException(ValidationException::class);
        $post->saveDraft($this->gallery($photo), '', 0);
    }

    public function test_failed_purge_is_retryable_and_does_not_expose_track_data(): void
    {
        $key = str_repeat('z', 20);
        $first = str_repeat('h', 20);
        $second = str_repeat('w', 20);
        $track = Upload::create(['key' => $key, 'kind' => 'track', 'name' => 'Trip.gpx', 'size' => 123,
            'track' => ['hidden' => ['key' => $first, 'distance' => 25398], 'whole' => ['key' => $second, 'distance' => 29123]]]);
        foreach ([$first, $second] as $variant) {
            Upload::disk()->put(Upload::trackPath($variant), '{}');
        }
        $post = Post::factory()->create(['html' => '<div data-track="'.$first.'"></div>']);
        $url = '/admin/media/'.$track->id;
        $this->get($url)->assertSee('Live')->assertDontSee('25398')->assertDontSee($second);
        $this->getJson('/admin/media/pick?kind=track')->assertDontSee($second)->assertDontSee('25398')
            ->assertJsonPath('items.0.reuseUrl', $url.'/track');
        $this->getJson($url.'/track')->assertExactJson($track->forBlock());
        $this->delete($url, ['confirm' => '1'])->assertSessionHasErrors('media');
        $post->delete();
        Http::fakeSequence()->push(['success' => false])->push(['success' => true]);
        $this->delete($url, ['confirm' => '1'])->assertRedirect();
        $this->assertSame([], Upload::disk()->allFiles());
        $this->get('/admin/media')->assertSee('Retry cleanup');
        $this->getJson('/admin/media/pick?kind=track')->assertJsonCount(0, 'items');
        $this->post($url.'/retry')->assertSessionHasNoErrors();
        $this->get('/admin/media')->assertDontSee('Trip.gpx');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => count($request['files']) === 4
            && in_array("https://example.test/tracks/{$first}.gpx", $request['files'], true)
            && in_array("https://example.test/tracks/{$second}.json", $request['files'], true));
    }

    public function test_stale_track_links_cannot_be_added_after_cleanup_even_without_rendered_html(): void
    {
        $variant = str_repeat('h', 20);
        $track = Upload::create(['key' => str_repeat('k', 20), 'kind' => 'track', 'name' => 'Track.gpx', 'size' => 123,
            'track' => ['hidden' => null, 'whole' => ['key' => $variant]]]);
        Upload::disk()->put(Upload::trackPath($variant), '{}');
        $track->delete();
        $this->get("/tracks/{$variant}.json")->assertNotFound();
        $this->get("/tracks/{$variant}.gpx")->assertNotFound();
        $this->expectException(ValidationException::class);
        Post::factory()->draft()->create()->saveDraft([
            ['type' => 'Markdown', 'props' => ['text' => "[Map](/tracks/{$variant}.gpx)"]],
        ], '', 0);
    }

    public function test_attachment_is_removed_without_credentials_and_pending_cleanup_remains_visible(): void
    {
        config(['services.cloudflare.token' => null]);
        $file = Upload::storeFile(UploadedFile::fake()->create('Trip.pdf'), $this->editor);
        $this->delete('/admin/media/'.$file->id, ['confirm' => '1'])->assertRedirect();
        $this->get('/files/'.$file->key)->assertNotFound();
        Storage::disk('uploads')->assertMissing($file->filePath());
        $this->get('/admin/media')->assertSee('Retry cleanup')->assertSee('Cloudflare');
        Http::assertNothingSent();
    }
}
