<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
