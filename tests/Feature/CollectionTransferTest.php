<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CollectionTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Catalog $catalog;

    private CmsCollection $collection;

    private CmsItem $item;

    private string $cost;

    private string $notes;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer', 'manager'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->actingAs($this->editor);
        $this->catalog = app(Catalog::class);
        $this->collection = $this->catalog->saveCollection(null, ['name' => 'Shelters', 'fields' => [
            Fields::title(), ['label' => 'Price', 'type' => 'number'], ['label' => 'Notes', 'type' => 'long_text'],
        ]], 0, $this->editor);
        $this->catalog->publish($this->collection, 1, $this->editor);
        [, $this->cost,$this->notes] = array_column($this->collection->live['fields'], 'id');
        $this->item = $this->catalog->saveItem($this->collection, null, ['slug' => 'test', 'values' => [
            'title' => '=Example', $this->cost => '-1.25', $this->notes => "\tA note, with \"quotes\"\nand two lines.",
        ]], 0, $this->editor);
        $this->catalog->publish($this->item, 1, $this->editor);
        $this->path = '/admin/collections/'.$this->collection->id;
    }

    private function preview(string $file, string $type = 'csv'): TestResponse
    {
        return $this->from($this->path.'/transfer')->post($this->path.'/transfer', ['file' => UploadedFile::fake()->createWithContent('items.'.$type, $file)]);
    }

    private function apply(string $token): TestResponse
    {
        return $this->post($this->path.'/transfer/apply', ['token' => $token, 'confirm' => 1]);
    }

    public function test_export_roundtrips_multiline_cells_and_neutralizes_operators(): void
    {
        $this->get($this->path.'/transfer')->assertOk()->assertSee('Download CSV')->assertSee($this->cost);
        foreach (['csv', 'json'] as $format) {
            $file = $this->get($this->path.'/export/'.$format)->assertOk()->assertDownload()->streamedContent();
            if ($format === 'csv') {
                $this->assertStringContainsString("'=Example", $file);
                $this->assertStringContainsString("'-1.25", $file);
                $this->assertStringContainsString("'\tA note", $file);
            }
            $this->preview($file, $format)->assertSessionHasNoErrors()->assertOk()->assertViewHas('unchanged', 1)->assertDontSee('Save 1 draft');
        }
    }

    public function test_new_csv_labels_preview_then_apply_once_bound_to_current_editor(): void
    {
        $preview = $this->preview("Name,Price\nHut,0\n")->assertSessionHasNoErrors()->assertOk()->assertSee('Save 1 draft');
        $this->assertSame(1, $this->collection->items()->count());
        $token = $preview->viewData('token');
        $this->post($this->path.'/transfer/apply', ['token' => $token])->assertSessionHasErrors('confirm');
        $this->actingAs(User::factory()->create(['oauth_subject' => 'manager']));
        $this->apply($token)->assertSessionHasErrors('file');
        $this->actingAs($this->editor);
        $this->apply($token)->assertSessionHasNoErrors();
        $this->assertSame(2, $this->collection->items()->count());
        $draft = $this->collection->items()->whereNull('live')->firstOrFail();
        $this->assertSame('Hut', $draft->draft['values']['title']);
        $this->assertSame(0, $draft->draft['values'][$this->cost]);
        $this->apply($token)->assertSessionHasErrors('file');
        $this->assertSame(2, $this->collection->items()->count());
    }

    public function test_updates_preserve_omitted_values_and_do_not_publish(): void
    {
        $file = json_decode($this->get($this->path.'/export/json')->streamedContent(), true);
        $file['items'][0]['values'] = ['title' => 'New title'];
        $preview = $this->preview(json_encode($file), 'json')->assertSessionHasNoErrors()->assertOk()->assertSee('Current draft');
        $this->apply($preview->viewData('token'))->assertSessionHasNoErrors();
        $this->assertSame('=Example', $this->item->refresh()->live['values']['title']);
        $this->assertSame('New title', $this->item->draft['values']['title']);
        $this->assertSame('-1.25', $this->item->draft['values'][$this->cost]);
        $this->preview(json_encode($file), 'json')->assertSessionHasErrors('file');
    }

    public function test_conflicting_late_row_rolls_back_the_whole_plan_and_schema_changes_abort(): void
    {
        $file = json_decode($this->get($this->path.'/export/json')->streamedContent(), true);
        $file['items'][0]['values']['title'] = 'Update';
        array_unshift($file['items'], ['values' => ['title' => 'New']]);
        $preview = $this->preview(json_encode($file), 'json')->assertSessionHasNoErrors()->assertOk();
        $this->catalog->saveItem($this->collection, $this->item, ['values' => ['title' => 'Concurrent']], 2, $this->editor);
        $this->apply($preview->viewData('token'))->assertSessionHasErrors('revision');
        $this->assertSame(1, $this->collection->items()->count());
        $this->assertSame('Concurrent', $this->item->refresh()->draft['values']['title']);
        $next = $this->preview("Name\nNew")->assertSessionHasNoErrors()->assertOk();
        $this->catalog->saveCollection($this->collection, ['name' => 'New name'] + $this->collection->draft, 2, $this->editor);
        $this->apply($next->viewData('token'))->assertSessionHasErrors('file');
        $this->assertSame(1, $this->collection->items()->count());
    }

    public function test_imported_drafts_are_ticked_and_publish_together(): void
    {
        $offline = $this->catalog->saveItem($this->collection, null, ['values' => ['title' => 'Unfinished']], 0, $this->editor);
        $preview = $this->preview("Name,Price\nEast hut,5\nWest hut,6\n")->assertOk();
        $this->apply($preview->viewData('token'))->assertRedirect($this->path.'/drafts')->assertSessionHas('status', '2 saved as drafts. Check them, then publish.');
        [$east, $west] = $this->collection->items()->whereKeyNot([$this->item->id, $offline->id])->orderBy('id')->get()->all();

        // The import stays picked out when the page is reloaded.
        foreach ([1, 2] as $_) {
            $page = $this->get($this->path.'/drafts')->assertOk()->assertSee('East hut')->assertDontSee('Unfinished')->assertDontSee('=Example');
            $this->assertSame(2, substr_count($page->getContent(), ' checked>'));
        }
        $this->post($this->path.'/drafts', ['items' => [$east->id => 1, $west->id => 1]])->assertRedirect($this->path.'/items')->assertSessionHas('status', '2 published.');
        $this->assertSame('East hut', $east->refresh()->live['values']['title']);
        $this->assertSame(2, $west->refresh()->published_revision);
        $this->assertNull($offline->refresh()->live);

        // Other drafts are offered, but not picked for the editor.
        $this->get($this->path.'/items')->assertSee('Publish drafts (1)');
        $this->get($this->path.'/drafts')->assertSee('Unfinished')->assertDontSee('East hut')->assertDontSee(' checked>', false);
        $this->catalog->publish($offline, 1, $this->editor);
        $this->get($this->path.'/items')->assertDontSee('Publish drafts');
        $this->get($this->path.'/drafts')->assertSee('Everything is published.');
    }

    public function test_one_draft_that_cannot_be_published_holds_back_the_rest(): void
    {
        $fields = $this->collection->live['fields'];
        $fields[1]['required'] = true;
        $this->catalog->saveCollection($this->collection, ['name' => 'Shelters', 'fields' => $fields], 2, $this->editor);
        $this->catalog->publish($this->collection->refresh(), 3, $this->editor);
        $save = fn (array $values) => $this->catalog->saveItem($this->collection, null, ['values' => $values], 0, $this->editor);
        [$good, $bad] = [$save(['title' => 'Good', $this->cost => 1]), $save(['title' => 'No price'])];
        $url = $this->path.'/drafts';

        $this->from($url)->followingRedirects()->post($url, ['items' => [$good->id => 1, $bad->id => 1]])->assertOk()->assertSee('No price · Price')
            ->assertSee('name="items['.$good->id.']" value="1" aria-label="Good" checked', false);
        $this->assertNull($good->refresh()->live);
        $this->assertSame(1, $good->revision);
        $this->assertSame(1, $good->versions()->count());

        // A draft that changed since the page was opened is not published unseen.
        $this->post($url, ['items' => [$good->id => 7]])->assertSessionHasErrors('items');
        $this->assertNull($good->refresh()->live);

        $other = $this->catalog->saveCollection(null, ['name' => 'Other', 'fields' => [Fields::title()]], 0, $this->editor);
        $this->catalog->publish($other, 1, $this->editor);
        $foreign = $this->catalog->saveItem($other, null, ['values' => ['title' => 'Foreign']], 0, $this->editor);
        foreach ([[], ['items' => []], ['items' => ['x' => 1]], ['items' => [$foreign->id => 1]], ['items' => array_fill(1, 201, 1)], ['items' => [$good->id => 'all']]] as $data) {
            $this->post($url, $data)->assertSessionHasErrors();
        }
        $this->assertNull($foreign->refresh()->live);
        $trips = CmsCollection::where('system_key', 'trips')->sole();
        $this->get("/admin/collections/{$trips->id}/drafts")->assertNotFound();
        $this->post("/admin/collections/{$trips->id}/drafts", ['items' => [1 => 1]])->assertNotFound();
        $this->actingAs(User::factory()->create())->post($url, ['items' => [$good->id => 1]])->assertForbidden();
        $this->assertNull($good->refresh()->live);
    }

    public function test_drafts_that_link_to_each_other_publish_together(): void
    {
        $fields = [...$this->collection->live['fields'], ['type' => 'reference', 'label' => 'Next', 'collection_id' => $this->collection->id]];
        $this->catalog->saveCollection($this->collection, ['name' => 'Shelters', 'fields' => $fields], 2, $this->editor);
        $this->catalog->publish($this->collection->refresh(), 3, $this->editor);
        $next = $this->collection->live['fields'][3]['id'];
        $items = array_map(fn (string $title) => $this->catalog->saveItem($this->collection, null, ['values' => compact('title')], 0, $this->editor), ['A', 'B', 'C', 'D']);
        // A links to C, C to B, and B back to A. D is left out.
        foreach ([[0, 2], [2, 1], [1, 0]] as [$from, $to]) {
            $this->catalog->saveItem($this->collection, $items[$from], ['values' => ['title' => $items[$from]->draft['values']['title'], $next => $items[$to]->id]], 1, $this->editor);
        }
        $url = $this->path.'/drafts';
        $this->post($url, ['items' => [$items[0]->id => 2, $items[2]->id => 2]])->assertSessionHasErrors(['items' => 'C · A related item is missing, in another collection or unpublished. Check its status.']);
        $this->assertSame(4, $this->collection->items()->whereNull('live')->count());
        $this->post($url, ['items' => [$items[0]->id => 2, $items[1]->id => 2, $items[2]->id => 2]])->assertSessionHasNoErrors();
        $this->assertSame([$items[3]->id], $this->collection->items()->whereNull('live')->pluck('id')->all());
        $this->assertSame([$items[1]->id], array_map(fn (string $url) => (int) basename($url), array_keys(Catalog::incoming($items[0]))));
    }

    public function test_a_batch_locks_the_site_before_it_reads(): void
    {
        $draft = $this->catalog->saveItem($this->collection, null, ['values' => ['title' => 'Hut']], 0, $this->editor);
        DB::enableQueryLog();
        $this->catalog->publishItems($this->collection, [$draft->id => 1], $this->editor);
        $this->assertMatchesRegularExpression('/^select \\* from .sites. /', DB::getQueryLog()[0]['query']);
    }

    public function test_an_import_is_picked_out_only_in_its_own_collection(): void
    {
        $other = $this->catalog->saveCollection(null, ['name' => 'Other', 'fields' => [Fields::title()]], 0, $this->editor);
        $this->catalog->publish($other, 1, $this->editor);
        $this->catalog->saveItem($other, null, ['values' => ['title' => 'Waiting']], 0, $this->editor);
        $this->apply($this->preview("Name,Price\nHut,5\n")->viewData('token'));
        $this->get("/admin/collections/{$other->id}/drafts")->assertOk()->assertSee('Waiting')->assertDontSee(' checked>', false);
    }

    public function test_every_draft_in_a_long_list_can_be_reached(): void
    {
        $rows = array_map(fn (int $id) => [
            'site_id' => $this->collection->site_id, 'collection_id' => $this->collection->id, 'revision' => 1,
            'draft' => json_encode(['slug' => "hut-$id", 'values' => ['title' => "Hut $id."]]), 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 201));
        foreach (array_chunk($rows, 50) as $chunk) {
            CmsItem::insert($chunk);
        }
        $url = $this->path.'/drafts';
        $this->get($url)->assertOk()->assertSee('Showing 1–200 of 201')->assertSee('Hut 200.')->assertDontSee('Hut 201.')->assertSee('drafts?page=2');
        $this->get($url.'?page=2')->assertOk()->assertSee('Hut 201.')->assertDontSee('Hut 200.');
        $last = $this->collection->items()->latest('id')->firstOrFail();
        $this->post($url, ['items' => [$last->id => 1]])->assertSessionHasNoErrors();
        $this->assertNotNull($last->refresh()->live);
        $this->get($url.'?page=2')->assertSee('Nothing is waiting on this page.');
    }

    public function test_invalid_files_and_wrong_destination_are_rejected_before_writes(): void
    {
        foreach (["Name,Name\nOne,Two", "Name,Price\nOne,abc", "Name,_id\nOne,1", "Name\nOne,two", "Unknown\nOne", "Name\n".str_repeat("Item\n", 201)] as $file) {
            $this->preview($file)->assertSessionHasErrors('file');
        }
        $file = json_decode($this->get($this->path.'/export/json')->streamedContent(), true);
        $this->preview(json_encode(['site_id' => 777] + $file), 'json')->assertSessionHasErrors('file');
        $this->preview(json_encode(['collection_id' => 888] + $file), 'json')->assertSessionHasErrors('file');
        $this->assertSame(1, $this->collection->items()->count());
        $this->actingAs(User::factory()->create())->get($this->path.'/export/json')->assertForbidden();
    }
}
