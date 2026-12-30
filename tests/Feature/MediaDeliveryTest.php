<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use App\Uploads\DeliveryCopy;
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

    public function test_collection_image_uses_prevent_deletion_and_serve_only_the_live_selection(): void
    {
        Storage::fake('uploads');
        Storage::fake('delivery');
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila', 'filesystems.media_delivery' => 'redirect', 'filesystems.media_public_origin' => 'https://assets.example.test']);
        $this->actingAs($editor = User::factory()->create(['oauth_subject' => 'writer']));
        $key = str_repeat('r', 20);
        $photo = Upload::create(['key' => $key, 'kind' => 'photo', 'name' => 'example.jpg', 'width' => 480, 'height' => 320, 'widths' => [480], 'size' => 3]);
        Upload::disk()->put(Upload::photoPath($key, 480), 'abc');
        $catalog = app(Catalog::class);
        $collection = $catalog->saveCollection(null, ['name' => 'Scenes', 'fields' => [Fields::title(), ['type' => 'image', 'label' => 'Image']]], 0, $editor);
        $catalog->publish($collection, 1, $editor);
        $field = $collection->live['fields'][1]['id'];
        $item = $catalog->saveItem($collection, null, ['values' => ['title' => 'Spring', $field => ['key' => $key, 'alt' => 'Buds']]], 0, $editor);
        $this->delete('/admin/media/'.$photo->id, ['confirm' => 1])->assertSessionHasErrors('media');
        $this->app['auth']->forgetGuards();
        $this->get("/media/$key/480.webp")->assertNotFound();
        $catalog->publish($item, 1, $editor);
        DeliveryCopy::drain();
        $path = "sites/1/media/$key/480.webp";
        Storage::disk('delivery')->assertExists($path);
        $this->get("/media/$key/480.webp")->assertRedirect("https://assets.example.test/$path");
        $catalog->withdraw($item, 2, $editor);
        DeliveryCopy::drain();
        Storage::disk('delivery')->assertMissing($path);
        $this->get("/media/$key/480.webp")->assertNotFound();
        $catalog->archive($item, 3, $editor);
        $this->actingAs($editor)->delete('/admin/media/'.$photo->id, ['confirm' => 1])->assertSessionHasErrors('history');
    }
}
