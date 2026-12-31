<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Catalog $catalog;

    private const URL = '/admin/collections';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->catalog = app(Catalog::class);
    }

    public function test_editor_can_create_review_publish_search_rename_and_archive_an_item(): void
    {
        $this->get(self::URL)->assertRedirect();
        $this->actingAs(User::factory()->create())->post(self::URL, ['name' => 'Unwanted'])->assertForbidden();
        $this->actingAs($this->editor);
        $this->get(self::URL)->assertOk()->assertSee('New collection');
        $this->post(self::URL, ['name' => 'Huts'])->assertSessionHasNoErrors();
        $collection = CmsCollection::where('draft->name', 'Huts')->firstOrFail();
        $base = self::URL.'/'.$collection->id;
        $this->get($base.'/fields')->assertOk()->assertSee('Add a field')->assertSee('Image gallery');
        $this->put($base.'/fields', ['revision' => 1, 'name' => 'Huts', 'complete' => 1, 'fields' => [Fields::title(), ['label' => 'Region', 'type' => 'choice', 'choices' => "West\nEast"]]])->assertSessionHasNoErrors();
        $this->get($base.'/review')->assertOk()->assertSee('Publish fields')->assertSee('Region');
        $this->post($base.'/review', ['revision' => 2, 'action' => 'publish'])->assertSessionHasNoErrors();
        $id = $collection->refresh()->live['fields'][1]['id'];
        $this->get($base.'/items/new')->assertOk()->assertSee('Region')->assertSee('West');
        $payload = ['revision' => 0, 'schema_revision' => 3, 'complete' => 1, 'values' => ['title' => 'Snow 25%', $id => 'West']];
        $this->post($base.'/items', $payload)->assertSessionHasNoErrors();
        $item = $collection->items()->firstOrFail();
        $edit = $base.'/items/'.$item->id;
        $review = $base.'/review/'.$item->id;
        $this->get($edit)->assertOk()->assertSee('Snow 25%');
        $this->get($base.'/items?q=%25&choice=West')->assertOk()->assertSee('Snow 25%');
        $this->get($base.'/items?q=%25&choice=East')->assertOk()->assertDontSee('Snow 25%');
        $this->get($review)->assertOk()->assertSee('West')->assertSee('Publish item');
        $this->post($review, ['revision' => 1, 'action' => 'publish'])->assertSessionHasNoErrors();
        $payload['values']['title'] = 'Snow';
        $this->put($edit, $payload)->assertSessionHasErrors('revision');
        $this->put($edit, ['revision' => 2] + $payload)->assertSessionHasNoErrors();
        $this->get($review)->assertOk()->assertSee('Snow 25%')->assertSee('Snow');
        $this->post($review, ['revision' => 3, 'action' => 'archive'])->assertSessionHasNoErrors();
        $this->get($base.'/items?filter=archived')->assertOk()->assertSee('Snow');
        $this->get($review)->assertOk()->assertSee('Restore to draft');
        $this->post($review, ['revision' => 4, 'action' => 'restore', 'version' => $item->versions()->firstOrFail()->id])->assertSessionHasNoErrors();
        $this->assertNull($item->refresh()->archived_at);
        $this->assertNull($item->live);
    }

    public function test_rich_form_and_historical_values_render_and_mismatched_parent_is_rejected(): void
    {
        $this->actingAs($this->editor);
        $other = $this->catalog->saveCollection(null, ['name' => 'Other', 'fields' => [Fields::title()]], 0, $this->editor);
        $this->catalog->publish($other, 1, $this->editor);
        $target = $this->catalog->saveItem($other, null, ['values' => ['title' => 'Target']], 0, $this->editor);
        $this->catalog->publish($target, 1, $this->editor);
        $post = Post::factory()->create();
        $image = Upload::create(['key' => str_repeat('a', 20), 'name' => 'ridge.jpg', 'kind' => 'photo', 'width' => 480, 'height' => 320, 'widths' => [480], 'size' => 1234]);
        $file = Upload::create(['key' => str_repeat('b', 20), 'name' => 'notes.pdf', 'kind' => 'file', 'size' => 234]);
        $version = ['distance' => 8047, 'gain' => null, 'high' => null];
        $track = Upload::create(['key' => str_repeat('c', 20), 'name' => 'loop.gpx', 'kind' => 'track', 'size' => 234, 'track' => ['hidden' => null, 'whole' => ['key' => str_repeat('d', 20)] + $version]]);
        $fields = [Fields::title()];
        foreach (Fields::TYPES as $type => $label) {
            $fields[] = ['type' => $type, 'label' => $label, 'options' => ['East', 'West'], 'collection_id' => $other->id, 'multiple' => true];
        }
        $schema = $this->catalog->saveCollection(null, ['name' => 'Rich', 'fields' => $fields], 0, $this->editor);
        $this->catalog->publish($schema, 1, $this->editor);
        $form = ['title' => 'Name'];
        foreach (array_slice($schema->live['fields'], 1) as $field) {
            $form[$field['id']] = match ($field['type']) {
                'boolean' => '0','choice' => 'East','multi_choice' => ['East', 'West'],'number' => '0.25',
                'date' => '2026-11-12','datetime' => '2026-11-12T12:00','link' => ['url' => 'https://example.test', 'post_id' => ''],
                'post' => [$post->id],'reference' => [$target->id],'image' => ['key' => $image->key, 'alt' => 'Sunset'],
                'gallery' => [['key' => $image->key], ['key' => '']],'file' => ['key' => $file->key], 'location' => '39.1178,-106.4454',
                'track' => ['key' => $track->key, 'ends' => 'shown'], default => 'Text',
            };
        }
        $base = self::URL.'/'.$schema->id;
        $this->get($base.'/fields')->assertOk()->assertSee('Related collection');
        $this->post($base.'/items', ['revision' => 0, 'schema_revision' => 2, 'complete' => 1, 'values' => $form])->assertSessionHasNoErrors();
        $item = $schema->items()->firstOrFail();
        $this->get($base.'/items/'.$item->id)->assertOk()->assertSee('ridge.jpg')->assertSee('notes.pdf')->assertSee('Sunset');
        $this->get($base.'/review/'.$item->id)->assertOk()->assertSee('Target')->assertSee('notes.pdf')->assertSee('Sunset');
        $this->get($base.'/items/'.$target->id)->assertNotFound();
        $this->post($base.'/review/'.$target->id, ['revision' => 2, 'action' => 'archive'])->assertNotFound();
        $this->assertNull($target->refresh()->archived_at);
        $this->post($base.'/review/'.$item->id, ['revision' => 1, 'action' => 'publish'])->assertSessionHasNoErrors();
        $this->get(self::URL.'/'.$other->id.'/items/'.$target->id)->assertOk()->assertSee('Used by published items');
    }
}
