<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Presentation;
use App\Models\CmsCollection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_published_layouts_create_paths_and_both_renames_preserve_history(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($user = User::factory()->create(['oauth_subject' => 'writer']));
        $catalog = app(Catalog::class);
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $item = $catalog->saveItem($peaks, null, ['values' => ['title' => 'First', 'elevation' => 14200]], 0, $user);
        $catalog->publish($item, 1, $user);
        $design = ['prefix' => 'peaks', 'lines' => [['field' => 'elevation', 'before' => 'Elevation ', 'after' => ' ft', 'card' => true]], 'sort' => 'title', 'direction' => 'asc', 'limit' => 5];
        $layout = app(Presentation::class);
        $layout->save($peaks, $design, 0, $user);
        $this->get('/peaks/first')->assertNotFound();
        $layout->publish($peaks, 1, $user);
        $this->get('/peaks/first')->assertOk()->assertSee('Elevation 14,200 ft');
        $item = $catalog->saveItem($peaks, $item, ['values' => ['title' => 'Second', 'elevation' => 14000]], 2, $user);
        $this->get('/peaks/first')->assertSee('First')->assertDontSee('Second');
        $catalog->publish($item, 3, $user);
        $layout->save($peaks, ['prefix' => 'ranges'] + $design, 2, $user);
        $layout->publish($peaks, 3, $user);
        $this->get('/peaks/first')->assertStatus(301)->assertHeader('Location', '/ranges/second');
        $this->get('/peaks/second')->assertStatus(301)->assertHeader('Location', '/ranges/second');
        $this->get('/ranges/second')->assertOk()->assertSee('14,000 ft');
        $this->get('/sitemap.xml')->assertSee('/ranges/second')->assertDontSee('/peaks/first');
        $catalog->withdraw($item, 4, $user);
        $this->get('/peaks/first')->assertNotFound();
        $this->get('/ranges/second')->assertNotFound();
    }
}
