<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_assets_require_editor_and_publication_is_variant_specific(): void
    {
        Storage::fake('uploads');
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $hidden = str_repeat('h', 20);
        $whole = str_repeat('w', 20);
        $url = "/tracks/$hidden.json";
        Upload::create(['kind' => 'track', 'key' => str_repeat('a', 20), 'size' => 1, 'name' => 'trail.gpx', 'track' => ['hidden' => ['key' => $hidden], 'whole' => ['key' => $whole]]]);
        foreach ([$hidden, $whole] as $key) {
            Upload::disk()->put(Upload::trackPath($key), '{"lines":[]}');
        }
        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['oauth_subject' => 'writer']))->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->app['auth']->forgetGuards();
        $post = Post::factory()->create(['html' => '<div data-track="'.$hidden.'"></div>']);
        $this->get($url)->assertOk()->assertHeaderMissing('Set-Cookie');
        $this->get("/tracks/$whole.json")->assertNotFound();
        $post->withdraw();
        $this->get($url)->assertNotFound();
    }
}
