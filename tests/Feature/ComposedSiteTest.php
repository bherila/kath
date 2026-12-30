<?php

namespace Tests\Feature;

use App\Blocks\BlockHtml;
use App\Blocks\BlockTree;
use App\Collections\Catalog;
use App\Collections\Presentation;
use App\Layouts\LayoutLibrary;
use App\Models\CmsCollection;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ComposedSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_component_and_list_publication_stay_with_their_site_across_identical_routes(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['author'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($author = User::factory()->create(['oauth_subject' => 'author']));
        $catalog = app(Catalog::class);
        $layout = app(Presentation::class);
        $first = Site::current();
        $second = Site::provision('river.example.test', ['author']);
        foreach (['Lake' => $first, 'River' => $second] as $name => $site) {
            $site->run(function () use ($author, $name, $catalog, $layout): void {
                $peaks = CmsCollection::where('system_key', 'peaks')->sole();
                $layout->save($peaks, ['prefix' => 'summits', 'lines' => [['field' => 'elevation', 'card' => true]], 'sort' => 'title', 'direction' => 'asc', 'limit' => 10], 0, $author);
                $layout->publish($peaks, 1, $author);
                $peak = $catalog->saveItem($peaks, null, ['slug' => 'twin', 'values' => ['title' => $name.' summit', 'elevation' => 14020]], 0, $author);
                $catalog->publish($peak, 1, $author);
                $page = Post::factory()->draft()->create(['page_path' => '/guide']);
                $page->saveDraft(BlockTree::clean([['type' => 'CollectionList', 'props' => ['id' => 'tours', 'heading' => 'Tours', 'collection' => (string) $peaks->id]]]), BlockHtml::clean('<div data-collection-list="tours"></div>'), 0);
                $page->publish($author, 1);
            });
        }
        $header = LayoutPart::where('code', 'header')->sole();
        LayoutLibrary::save($header, $header->revision, $author, 'Header', [...$header->draft, ['kind' => 'text', 'text' => 'Lake alerts']]);
        $this->get('/guide')->assertOk()->assertDontSee('Lake alerts')->assertSee('Lake summit')->assertSee('/summits/twin');
        $header->refresh();
        LayoutLibrary::publish($header, $header->revision, LayoutLibrary::review($header)['impact']);
        foreach (['/guide', '/summits/twin'] as $path) {
            $this->get($first->origin().$path)->assertOk()->assertSee('Lake alerts')->assertSee('Lake summit')->assertDontSee('River summit');
            $this->get($second->origin().$path)->assertOk()->assertDontSee('Lake alerts')->assertDontSee('Lake summit')->assertSee('River summit');
        }
    }

    public function test_old_page_and_item_addresses_keep_their_owners_on_publication_failure(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['author'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($author = User::factory()->create(['oauth_subject' => 'author']));
        $catalog = app(Catalog::class);
        $layout = app(Presentation::class);
        $page = Post::factory()->create(['page_path' => '/peaks/pine']);
        $page->saveDetails(['page_path' => '/guide'], 0);
        $page->publish($author);
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $layout->save($peaks, ['prefix' => 'peaks', 'lines' => [], 'sort' => 'title', 'direction' => 'asc', 'limit' => 10], 0, $author);
        $layout->publish($peaks, 1, $author);
        $item = $catalog->saveItem($peaks, null, ['values' => ['title' => 'Cedar', 'elevation' => 14100]], 0, $author);
        $catalog->publish($item, 1, $author);
        $item = $catalog->saveItem($peaks, $item, ['values' => ['title' => 'Pine', 'elevation' => 14100]], 2, $author);
        try {
            $catalog->publish($item, 3, $author);
            $this->fail('Page redirect overwritten');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('redirect', $e->getMessage());
        }
        $this->get('/peaks/pine')->assertStatus(301)->assertHeader('Location', '/guide');
        $this->get('/peaks/cedar')->assertOk()->assertSee('Cedar');
        $this->assertSame('Pine', $item->fresh()->draft['values']['title']);
        $this->assertSame(3, $item->fresh()->revision);
    }
}
