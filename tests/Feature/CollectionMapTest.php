<?php

namespace Tests\Feature;

use App\Blocks\BlockHtml;
use App\Blocks\BlockTree;
use App\Collections\Catalog;
use App\Collections\Location;
use App\Collections\Presentation;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Map, Progress and List blocks that show a collection, and the location and track fields behind them. */
class CollectionMapTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Catalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('uploads');
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($this->editor = User::factory()->create(['oauth_subject' => 'writer']));
        $this->catalog = app(Catalog::class);
    }

    public function test_a_published_trip_marks_its_peak_on_the_map_the_count_and_the_list(): void
    {
        $peaks = $this->peaks();
        [$bierstadt, $elbert] = [$this->item($peaks, 'Mt. Bierstadt', 14064, 'Front', '39.5826,-105.6688'), $this->item($peaks, 'Mt. Elbert', 14438, 'Sawatch', ' 39.1178 , -106.4454 ')];
        $this->item($peaks, 'Unplaced', 14001, null, null);
        $id = (string) $peaks->id;
        $page = $this->page([
            ['type' => 'Track', 'props' => ['id' => 'map', 'show' => 'places', 'collection' => $id, 'height' => 'large']],
            ['type' => 'Progress', 'props' => ['id' => 'count', 'heading' => 'So far', 'collection' => $id, 'words' => 'climbed', 'group' => 'range']],
            ['type' => 'CollectionList', 'props' => ['id' => 'list', 'heading' => '', 'collection' => $id, 'view' => 'table', 'group' => 'range', 'words' => 'Climbed']],
        ]);
        $trip = $this->trip('Up Bierstadt', [$bierstadt->id]);

        $html = $this->get('/peaks')->assertOk()->assertDontSee('data-collection-list')->assertSee('is-large')
            ->assertSee('data-at="39.5826,-105.6688"', false)->assertSee('data-at="39.1178,-106.4454"', false)->assertDontSee('data-done')
            ->assertSee('<strong>0</strong> of 3 climbed', false)->assertDontSee('Up Bierstadt');
        // Choices keep their own order, and items without one come last.
        $html->assertSeeInOrder(['Sawatch', '0 of 1', 'Front', '0 of 1', 'Other', '0 of 1', '<th scope="col">Climbed</th>', 'Sawatch', 'Mt. Elbert', '14,438 ft', 'Front', 'Mt. Bierstadt', 'Other', 'Unplaced'], false);

        $trip->publish($this->editor, 0);
        $this->get('/peaks')->assertSee('<li data-at="39.5826,-105.6688" data-done="">', false)->assertSee('<li data-at="39.1178,-106.4454">', false)
            ->assertSee('<strong>1</strong> of 3 climbed', false)->assertSee('/blog/up-bierstadt')->assertSee('Jan 2, 2026');

        $trip->withdraw();
        $this->get('/peaks')->assertDontSee('data-done')->assertDontSee('/blog/up-bierstadt');
        $this->assertSame([$peaks->id], DB::table('cms_list_uses')->where('post_id', $page->id)->pluck('collection_id')->all());
        $this->assertNotNull($elbert);
    }

    public function test_a_trip_from_before_collections_counts_by_the_name_of_its_peak(): void
    {
        $peaks = $this->peaks();
        $this->item($peaks, 'Mt. Bierstadt', 14064, 'Front', '39.5826,-105.6688');
        $this->item($peaks, 'Twin', 14001, 'Front', null);
        $this->item($peaks, 'Twin', 14002, 'Front', null);
        Post::factory()->create(['title' => 'First one', 'peaks' => [['name' => 'mt. bierstadt', 'elevation' => 14064], ['name' => 'Twin', 'elevation' => 14001]]]);
        $this->page([['type' => 'Progress', 'props' => ['id' => 'count', 'collection' => (string) $peaks->id]]]);

        // Two peaks share the other name, so it can't be told which one was climbed.
        $this->get('/peaks')->assertSee('<strong>1</strong> of 3 done', false);
    }

    public function test_a_gpx_block_from_an_earlier_release_opens_saves_publishes_and_restores_unchanged(): void
    {
        $track = $this->gpx();
        $old = ['id' => 'Track-1', 'track' => $track, 'ends' => 'hidden', 'height' => 'medium', 'profile' => 'shown', 'download' => 'yes'];
        $html = '<div class="block-track" data-track="'.$track['hidden']['key'].'"><div class="track-map is-medium"></div></div>';
        $post = Post::factory()->create(['html' => $html]);
        // Two copies with one ID were accepted before, and still are.
        DB::table('posts')->where('id', $post->id)->update(['draft' => json_encode([['type' => 'Track', 'props' => $old], ['type' => 'Track', 'props' => $old]]), 'draft_html' => $html, 'draft_revision' => 1, 'published_revision' => 1]);
        $post->versions()->create(['user_id' => $this->editor->id, 'published' => true, 'blocks' => [['type' => 'Track', 'props' => $old]], 'html' => $html, 'details' => $post->details()]);
        $before = $this->get(route('blog.show', $post))->assertOk()->getContent();

        $this->getJson(route('admin.posts.editor', $post).'?offline=1')->assertOk()->assertJsonPath('blocks.0.props', $old);
        $this->putJson(route('admin.posts.draft', $post), ['blocks' => $post->fresh()->draft, 'html' => $html, 'revision' => 1])->assertOk();
        $saved = $post->fresh()->draft[0]['props'];
        $this->assertEquals($old, array_intersect_key($saved, $old));
        $this->assertSame(['track', '', ''], [$saved['show'], $saved['collection'], $saved['place']]);
        $post->fresh()->publish($this->editor, 2);
        $this->assertSame($html, $post->fresh()->html);
        $this->assertDatabaseHas('published_media', ['asset' => $track['hidden']['key']]);
        $this->assertDatabaseMissing('published_media', ['asset' => $track['whole']['key']]);
        $this->assertDatabaseCount('cms_list_uses', 0);

        $first = $post->versions()->reorder('id')->first();
        $post->fresh()->restore($first, $this->editor, 2);
        $this->assertEquals([['type' => 'Track', 'props' => $old]], $post->fresh()->draft);
        $post->fresh()->publish($this->editor, 3);
        $token = '/<meta name="csrf-token"[^>]*>|nonce="[^"]*"/';
        $this->assertSame(preg_replace($token, '', $before), preg_replace($token, '', $this->get(route('blog.show', $post))->assertOk()->getContent()));
    }

    public function test_only_blocks_that_show_a_collection_need_their_own_id(): void
    {
        $places = fn (string $id): array => ['type' => 'Track', 'props' => ['id' => $id, 'show' => 'places', 'collection' => (string) $this->peaks()->id]];
        $this->assertCount(2, BlockTree::clean([$places('a'), $places('b')]));
        $this->expectException(InvalidArgumentException::class);
        BlockTree::clean([$places('a'), $places('a')]);
    }

    public function test_publishing_explains_what_a_collection_still_needs(): void
    {
        $plain = $this->catalog->saveCollection(null, ['name' => 'Huts', 'fields' => [['id' => 'title', 'label' => 'Name', 'type' => 'text', 'required' => true]]], 0, $this->editor);
        $this->catalog->publish($plain, 1, $this->editor);
        foreach (['Track' => 'Add a map location field to Huts', 'Progress' => 'Add a field for Huts to Trips'] as $type => $message) {
            try {
                $this->page([['type' => $type, 'props' => ['id' => 'x', 'show' => 'places', 'collection' => (string) $plain->id]]], '/'.strtolower($type));
                $this->fail("$type was published");
            } catch (ValidationException $error) {
                $this->assertStringContainsString($message, $error->getMessage());
            }
        }
    }

    public function test_removing_a_field_leaves_a_published_page_working(): void
    {
        $peaks = $this->peaks();
        $this->item($peaks, 'Mt. Elbert', 14438, null, null);
        $id = (string) $peaks->id;
        $this->page([
            ['type' => 'Track', 'props' => ['id' => 'map', 'show' => 'places', 'collection' => $id, 'place' => 'location']],
            ['type' => 'CollectionList', 'props' => ['id' => 'list', 'collection' => $id, 'view' => 'table', 'group' => 'range']],
        ]);
        // The layout must let go of a field before the collection can. Blocks fall back to what is left.
        $layout = app(Presentation::class);
        $layout->save($peaks, ['lines' => [['field' => 'elevation', 'card' => true]], 'sort' => 'elevation', 'direction' => 'desc', 'limit' => 100], 2, $this->editor);
        $layout->publish($peaks, 3, $this->editor);
        $peaks->refresh();
        $fields = array_values(array_filter($peaks->draft['fields'], fn (array $field) => ! in_array($field['id'], ['range', 'location'], true)));
        $this->catalog->saveCollection($peaks, ['name' => 'Peaks', 'fields' => $fields], $peaks->revision, $this->editor);
        $this->catalog->publish($peaks->refresh(), $peaks->revision, $this->editor);
        $this->get('/peaks')->assertOk()->assertSee('Mt. Elbert')->assertDontSee('data-places')->assertDontSee('Other');
    }

    public function test_the_editor_previews_settings_that_are_not_saved(): void
    {
        $peaks = $this->peaks();
        $this->item($peaks, 'Mt. Elbert', 14438, 'Sawatch', '39.1178,-106.4454');
        $url = "/admin/collections/{$peaks->id}/cards";
        $this->get($url)->assertOk()->assertSee('trip-cards');
        $this->get($url.'?type=Track&height=small')->assertOk()->assertSee('data-places')->assertSee('is-small');
        $this->get($url.'?type=Progress&words=climbed&group=range')->assertOk()->assertSee('of 1 climbed')->assertSee('Sawatch');
        $this->get($url.'?view=table&group=range')->assertOk()->assertSee('item-table');
        $this->getJson($url.'?type=Script')->assertUnprocessable();
        $this->assertSame(['id' => 'range', 'label' => 'Range', 'type' => 'choice'], collect($this->getJson(route('admin.posts.editor', Post::factory()->create()).'?offline=1')->json('layout.collections'))->firstWhere('id', (string) $peaks->id)['fields'][0]);
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect();
    }

    /** @return array<string, array{string, ?string}> */
    public static function locations(): array
    {
        return [
            'copied from a map' => ['39.117756123, -106.445358999', '39.117756, -106.445359'],
            'south and east' => [' -33.8568,151.2153 ', '-33.8568, 151.2153'],
            'whole numbers' => ['0,-0', '0, 0'],
            'latitude too far' => ['91, 0', null],
            'longitude too far' => ['0, 180.5', null],
            'one number' => ['39.1', null],
            'words' => ['Denver', null],
            'markup' => ['39.1, -106"><script>', null],
        ];
    }

    #[DataProvider('locations')]
    public function test_locations_are_kept_in_one_form(string $given, ?string $kept): void
    {
        $place = Location::parse($given);
        $this->assertSame($kept, $place ? Location::text($place) : null);
        $this->assertSame($kept, $kept === null ? null : Location::text(Location::parse($kept)));
    }

    public function test_an_item_page_shows_its_map_and_track_without_revealing_the_hidden_ends(): void
    {
        $track = $this->gpx();
        $routes = $this->catalog->saveCollection(null, ['name' => 'Routes', 'fields' => [
            ['id' => 'title', 'label' => 'Name', 'type' => 'text', 'required' => true],
            ['type' => 'location', 'label' => 'Trailhead'], ['type' => 'track', 'label' => 'Route'],
        ]], 0, $this->editor);
        $this->catalog->publish($routes, 1, $this->editor);
        [, $place, $route] = array_column($routes->live['fields'], 'id');
        $layout = app(Presentation::class);
        $layout->save($routes, ['prefix' => 'routes', 'lines' => [['field' => $place, 'card' => true], ['field' => $route, 'card' => true]], 'sort' => 'title', 'direction' => 'asc', 'limit' => 12], 0, $this->editor);
        $layout->publish($routes, 1, $this->editor);

        $base = "/admin/collections/{$routes->id}";
        $this->get($base.'/items/new')->assertOk()->assertSee('Morning run.gpx')->assertSee('Upload GPX')->assertSee('Latitude, longitude');
        $form = fn (string $ends): array => ['schema_revision' => 2, 'complete' => 1, 'values' => ['title' => 'Loop', $place => '39.1,-106.2', $route => ['key' => $track['key'], 'ends' => $ends]]];
        $this->post($base.'/items', ['revision' => 0] + $form('hidden'))->assertSessionHasNoErrors();
        $item = $routes->items()->sole();
        $this->assertSame(['key' => $track['key'], 'ends' => 'hidden'], $item->draft['values'][$route]);
        $this->get("$base/review/{$item->id}")->assertOk()->assertSee('Morning run.gpx')->assertSee('Start and end hidden');
        $this->assertDatabaseMissing('published_media', ['asset' => $track['hidden']['key']]);
        $this->catalog->publish($item, 1, $this->editor);

        $page = $this->get('/routes/loop')->assertOk()->assertSee('data-at="39.1, -106.2"', false)->assertSee('data-track="'.$track['hidden']['key'].'"', false)->assertSee('The start and end are left out');
        foreach ([$track['key'], $track['whole']['key'], 'Morning run'] as $secret) {
            $page->assertDontSee($secret);
        }
        $this->assertDatabaseHas('published_media', ['asset' => $track['hidden']['key']]);
        $this->assertDatabaseMissing('published_media', ['asset' => $track['whole']['key']]);
        $this->assertDatabaseMissing('published_media', ['asset' => $track['key']]);
        // Cards say it in words, so that a list doesn't draw a map for each item.
        $this->get("$base/cards")->assertSee('39.1, -106.2')->assertSee('miles')->assertDontSee('data-track');

        $this->put("$base/items/{$item->id}", ['revision' => 2] + $form('shown'))->assertSessionHasNoErrors();
        $this->catalog->publish($item->refresh(), 3, $this->editor);
        $this->get('/routes/loop')->assertSee('data-track="'.$track['whole']['key'].'"', false);
        $this->assertDatabaseMissing('published_media', ['asset' => $track['hidden']['key']]);

        // An export can be brought back unchanged, also with a location that starts like a formula.
        $this->catalog->saveItem($routes, $item->refresh(), ['slug' => 'loop', 'values' => [$place => '-33.8568, 151.2153'] + $item->draft['values']], 4, $this->editor);
        $file = $this->get("$base/export/csv")->assertOk()->streamedContent();
        $this->assertStringContainsString($track['key'], $file);
        $this->post("$base/transfer", ['file' => UploadedFile::fake()->createWithContent('routes.csv', $file)])->assertOk()->assertSee('0 new · 0 changed · 1 unchanged');

        $upload = Upload::sole();
        $this->get('/admin/media/'.$upload->id)->assertOk()->assertSee('Loop');
        $this->delete('/admin/media/'.$upload->id, ['confirm' => '1', 'history' => '1'])->assertSessionHasErrors('media');
    }

    public function test_a_page_can_take_over_a_categorys_address_and_give_it_back(): void
    {
        $page = $this->page([['type' => 'Markdown', 'props' => ['id' => 'a', 'text' => 'Mine']]], '/my-peaks', '<p>Mine</p>');
        Post::factory()->create(['title' => 'A climb', 'categories' => ['14ers'], 'html' => '<p><a href="/my-peaks">All of them</a></p>']);
        $draft = Post::factory()->draft()->create(['page_path' => '/later']);
        $categories = fn (?int $id): array => array_map(fn ($slug, $label) => compact('slug', 'label') + ['page_id' => $slug === '14ers' ? $id : null], array_keys(config('site.categories')), config('site.categories'));
        $this->get('/14ers')->assertSee('A climb')->assertDontSee('Mine');

        $this->put('/admin/settings', ['revision' => 0, 'categories' => $categories($draft->id)])->assertSessionHasErrors('categories.0.page_id');
        $this->put('/admin/settings', ['revision' => 0, 'categories' => $categories($page->id)])->assertSessionHasNoErrors();
        $this->get('/admin/health')->assertOk()->assertDontSee('Unlinked page')->assertDontSee('/my-peaks');
        $this->get('/admin/settings/categories')->assertOk()->assertSee('<option value="'.$page->id.'" selected>', false);
        $this->app['auth']->forgetGuards();
        $this->get('/14ers')->assertOk()->assertSee('Mine')->assertDontSee('A climb')->assertSee('<link rel="canonical" href="'.url('/14ers').'">', false);
        $this->get('/my-peaks')->assertStatus(302)->assertRedirect('/14ers');
        $map = $this->get('/sitemap.xml')->assertDontSee('/my-peaks')->getContent();
        $this->assertSame(1, substr_count($map, '/14ers</loc>'));

        // Taking the page offline brings the list of posts back at once.
        $page->fresh()->withdraw();
        $this->get('/14ers')->assertOk()->assertSee('A climb');
        // Saving other settings meanwhile keeps the page, so publishing it brings it back.
        $this->actingAs($this->editor)->get('/admin/settings/categories')->assertSee('<option value="'.$page->id.'" selected>Page (offline)</option>', false)->assertDontSee('value="'.$draft->id.'"', false);
        $this->put('/admin/settings', ['revision' => 1, 'categories' => $categories($page->id)])->assertSessionHasNoErrors();
        $this->put('/admin/settings', ['revision' => 2, 'categories' => $categories($draft->id)])->assertSessionHasErrors('categories.0.page_id');
        $page->fresh()->publish($this->editor);
        $this->get('/14ers')->assertSee('Mine');
        $this->put('/admin/settings', ['revision' => 2, 'categories' => $categories(null)])->assertSessionHasNoErrors();
        $this->get('/14ers')->assertSee('A climb');
        $this->get('/my-peaks')->assertOk()->assertSee('Mine');
    }

    private function peaks(): CmsCollection
    {
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        if (count($peaks->live['fields']) > 2) {
            return $peaks;
        }
        // Fixed IDs, as a collection has when it is brought in from another site.
        $peaks->draft = $peaks->live = ['name' => 'Peaks', 'fields' => [...$peaks->live['fields'],
            ['id' => 'range', 'label' => 'Range', 'type' => 'choice', 'options' => ['Sawatch', 'Front'], 'required' => false],
            ['id' => 'location', 'label' => 'Location', 'type' => 'location', 'required' => false]]];
        $peaks->save();
        $layout = app(Presentation::class);
        $layout->save($peaks, ['lines' => [['field' => 'elevation', 'after' => ' ft', 'card' => true], ['field' => 'range', 'card' => true]], 'sort' => 'elevation', 'direction' => 'desc', 'limit' => 100], 0, $this->editor);
        $layout->publish($peaks, 1, $this->editor);

        return $peaks;
    }

    private function item(CmsCollection $peaks, string $title, int $elevation, ?string $range, ?string $location): CmsItem
    {
        $item = $this->catalog->saveItem($peaks, null, ['slug' => 'peak-'.$elevation, 'values' => compact('title', 'elevation', 'range', 'location')], 0, $this->editor);
        $this->catalog->publish($item, 1, $this->editor);

        return $item;
    }

    private function trip(string $title, array $peaks): Post
    {
        $this->post('/admin/posts', ['title' => $title, 'categories' => ['skiing'], 'summary' => 'A hike', 'happened_on' => '2026-01-02',
            'schema_revision' => 1, 'complete' => 1, 'extra' => ['peaks' => $peaks]])->assertSessionHasNoErrors();

        return Post::where('title', $title)->sole();
    }

    private function page(array $blocks, string $path = '/peaks', ?string $html = null): Post
    {
        $page = Post::factory()->draft()->create(['title' => 'Page', 'page_path' => $path]);
        $clean = BlockTree::clean($blocks);
        $page->saveDraft($clean, BlockHtml::clean($html ?? implode('', array_map(fn (array $block) => '<div data-collection-list="'.$block['props']['id'].'"></div>', $clean))), 0);
        $page->publish($this->editor, 1);

        return $page;
    }

    private function gpx(): array
    {
        $points = '';
        for ($i = 0; $i <= 100; $i++) {
            $points .= '<trkpt lat="'.(39 + $i * 0.0005).'" lon="-106"><ele>'.(3000 + $i * 5).'</ele></trkpt>';
        }
        $gpx = '<gpx xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$points.'</trkseg></trk></gpx>';

        return $this->postJson('/admin/tracks', ['track' => UploadedFile::fake()->createWithContent('Morning run.gpx', $gpx)])->assertCreated()->json();
    }
}
