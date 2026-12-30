<?php

namespace Tests\Feature;

use App\Blocks\BlockHtml;
use App\Blocks\BlockTree;
use App\Collections\Catalog;
use App\Collections\Presentation;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionListTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_marker_is_bound_by_id_and_numeric_filter_is_not_lexical(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($user = User::factory()->create(['oauth_subject' => 'writer']));
        $catalog = app(Catalog::class);
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $layout = app(Presentation::class);
        $layout->save($peaks, ['lines' => [['field' => 'elevation', 'after' => ' ft', 'card' => true]], 'sort' => 'elevation', 'direction' => 'desc', 'limit' => 8, 'filter' => 'elevation', 'operator' => '>=', 'match' => '1000'], 0, $user);
        $layout->publish($peaks, 1, $user);
        $page = Post::factory()->draft()->create(['title' => 'Find a peak', 'page_path' => '/walks']);
        $blocks = BlockTree::clean([['type' => 'CollectionList', 'props' => ['id' => 'cards', 'heading' => 'Big hills', 'collection' => (string) $peaks->id]]]);
        $html = BlockHtml::clean('<div data-collection-list="cards"></div><div data-collection-list="bad"></div>');
        $page->saveDraft($blocks, $html, 0);
        $page->publish($user, 1);
        $this->get('/walks')->assertOk()->assertDontSee('Big hills');
        foreach ([999, 1010, 9898, 14230] as $height) {
            $item = $catalog->saveItem($peaks, null, ['values' => ['title' => 'Hill '.$height, 'elevation' => $height]], 0, $user);
            $catalog->publish($item, 1, $user);
        }
        $this->get('/walks')->assertOk()->assertSeeInOrder(['Big hills', 'Hill 14230', 'Hill 9898', 'Hill 1010'])->assertDontSee('Hill 999')->assertDontSee('data-collection-list')->assertSee('14,230 ft');
        $this->assertDatabaseCount('cms_list_uses', 1);
        $page->withdraw();
        $this->assertDatabaseCount('cms_list_uses', 0);
    }
}
