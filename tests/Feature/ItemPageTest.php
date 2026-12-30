<?php

namespace Tests\Feature;

use App\Blocks\BlockHtml;
use App\Blocks\BlockTree;
use App\Collections\Catalog;
use App\Collections\Presentation;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemPageTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private CmsCollection $peaks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($this->editor = User::factory()->create(['oauth_subject' => 'writer']));
        $this->peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $fields = [...$this->peaks->live['fields'], ['id' => 'photo', 'label' => 'Photo', 'type' => 'image'], ['id' => 'notes', 'label' => 'Notes', 'type' => 'long_text']];
        $schema = ['name' => 'Peaks', 'fields' => $fields];
        $this->peaks->forceFill(['draft' => $schema, 'live' => $schema])->save();
        $lines = [['field' => 'photo', 'card' => true], ['field' => 'elevation', 'before' => 'Elevation ', 'after' => ' ft', 'card' => true], ['field' => 'notes']];
        $layout = app(Presentation::class);
        $layout->save($this->peaks, ['prefix' => 'peaks', 'lines' => $lines, 'sort' => 'title', 'direction' => 'asc', 'limit' => 10], 0, $this->editor);
        $layout->publish($this->peaks, 1, $this->editor);
    }

    private function photo(string $name): Upload
    {
        $photo = new Upload(['key' => str_pad($name, 20, 'x'), 'kind' => 'photo', 'name' => $name.'.jpg', 'size' => 10, 'width' => 1200, 'height' => 800, 'widths' => [480, 1200], 'user_id' => $this->editor->id]);
        $photo->save();

        return $photo;
    }

    private function publish(array $values): void
    {
        $item = app(Catalog::class)->saveItem($this->peaks, null, ['values' => $values], 0, $this->editor);
        app(Catalog::class)->publish($item, 1, $this->editor);
    }

    private function listOn(string $path, string $title): void
    {
        $page = Post::factory()->draft()->create(['title' => $title, 'page_path' => $path]);
        $page->saveDraft(BlockTree::clean([['type' => 'CollectionList', 'props' => ['id' => 'c', 'heading' => '', 'collection' => (string) $this->peaks->id]]]), BlockHtml::clean('<div data-collection-list="c"></div>'), 0);
        $page->publish($this->editor, 1);
    }

    public function test_an_item_describes_itself_with_the_text_and_photo_on_its_page(): void
    {
        $photo = $this->photo('ridge');
        $this->publish(['title' => 'Pine', 'elevation' => 14100, 'photo' => ['key' => $photo->key, 'alt' => 'A "snowy" ridge'], 'notes' => "Start **early** & don't rush."]);

        $this->get('/peaks/pine')->assertOk()
            ->assertSee('<meta name="description" content="Start early &amp; don&#039;t rush.">', false)
            ->assertSee('<meta property="og:image" content="'.route('media', [$photo->key, 1200]).'">', false)
            ->assertSee('<meta property="og:image:alt" content="A &quot;snowy&quot; ridge">', false)
            ->assertSee('summary_large_image');
    }

    public function test_short_facts_stand_in_when_there_is_no_text_or_photo(): void
    {
        $this->publish(['title' => 'Pine', 'elevation' => 14100]);

        $this->get('/peaks/pine')->assertOk()->assertSee('<meta name="description" content="Elevation 14,100 ft">', false)->assertDontSee('og:image');
    }

    public function test_an_item_links_back_to_the_published_page_that_lists_it(): void
    {
        $this->publish(['title' => 'Pine', 'elevation' => 14100]);
        $this->listOn('/', 'Welcome home');
        $this->get('/peaks/pine')->assertOk()->assertDontSee('Welcome home');

        $this->listOn('/summits', 'All summits');
        $this->get('/peaks/pine')->assertSee('<a class="link" href="/summits">All summits</a>', false);

        Post::where('page_path', '/summits')->sole()->withdraw();
        $this->get('/peaks/pine')->assertOk()->assertDontSee('All summits');
    }

    public function test_the_item_form_shows_the_chosen_photo_without_listing_the_library(): void
    {
        $chosen = $this->photo('ridge');
        $this->photo('elsewhere');
        $url = route('admin.collections.items.store', $this->peaks);
        $values = ['title' => 'Pine', 'elevation' => 14100, 'photo' => ['key' => $chosen->key, 'alt' => 'A ridge']];
        $this->post($url, ['revision' => 0, 'schema_revision' => 1, 'complete' => 1, 'values' => $values])->assertSessionHasNoErrors();

        $item = $this->peaks->items()->sole();
        $this->assertSame(['key' => $chosen->key, 'alt' => 'A ridge'], $item->draft['values']['photo']);
        $this->get(route('admin.collections.items.edit', [$this->peaks, $item]))->assertOk()
            ->assertSee('ridge.jpg')->assertSee('A ridge')->assertSee('Choose from library')->assertDontSee('elsewhere.jpg');

        $chosen->delete();
        $this->get(route('admin.collections.items.edit', [$this->peaks, $item]))->assertOk()->assertSee('This image is unavailable.');
    }
}
