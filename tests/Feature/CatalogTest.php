<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\CatalogChanging;
use App\Collections\Fields;
use App\Collections\FieldValues;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Catalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->actingAs($this->editor);
        $this->catalog = app(Catalog::class);
    }

    private function rejected(callable $change): void
    {
        try {
            $change();
            $this->fail('Expected validation to stop this change.');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors());
        }
    }

    private function collection(array $fields = [], string $name = 'Huts'): CmsCollection
    {
        $draft = ['name' => $name, 'fields' => [Fields::title(), ...$fields]];
        $record = $this->catalog->saveCollection(null, $draft, 0, $this->editor);
        $this->assertNull($record->live);
        $this->catalog->publish($record, 1, $this->editor);

        return $record;
    }

    private function item(CmsCollection $collection, array $values = []): CmsItem
    {
        $record = $this->catalog->saveItem($collection, null, ['values' => $values + ['title' => 'Cabin']], 0, $this->editor);
        $this->assertNull($record->live);
        $this->catalog->publish($record, 1, $this->editor);

        return $record;
    }

    public function test_rename_preserves_identity_and_live_draft_and_history_are_distinct(): void
    {
        $schema = $this->collection([['type' => 'boolean', 'label' => 'Open'], ['type' => 'number', 'label' => 'Cost']]);
        [, $open,$cost] = array_column($schema->live['fields'], 'id');
        $item = $this->item($schema, [$open => '0', $cost => '0']);
        $this->assertFalse($item->live['values'][$open]);
        $this->assertSame(0, $item->live['values'][$cost]);
        $changed = $schema->draft;
        $changed['name'] = 'Cabins';
        $changed['fields'][1]['label'] = 'Available';
        $schema = $this->catalog->saveCollection($schema, $changed, 2, $this->editor);
        $this->assertSame('Huts', $schema->live['name']);
        $this->catalog->publish($schema, 3, $this->editor);
        $this->assertSame($open, $schema->live['fields'][1]['id']);
        foreach ([1, 2] as $index) {
            $removed = $changed;
            array_splice($removed['fields'], $index, 1);
            $this->rejected(fn () => $this->catalog->saveCollection($schema, $removed, 4, $this->editor));
        }
        $version = $item->versions()->firstOrFail();
        $this->assertSame('Open', $version->fields[1]['label']);
        $saved = $this->catalog->saveItem($schema, $item, ['values' => ['title' => 'Cabin 2']], 2, $this->editor);
        $this->assertSame('Cabin', $saved->live['values']['title']);
        $this->rejected(fn () => $this->catalog->saveItem($schema, $item, $item->draft, 2, $this->editor));
        $this->catalog->restore($saved, 3, $this->editor, $version->id);
        $this->assertSame('Cabin', $saved->draft['values']['title']);
        $this->assertSame(4, $saved->versions()->count());
    }

    public function test_only_published_relationships_block_but_dangling_draft_cannot_publish(): void
    {
        $target = $this->collection();
        $hut = $this->item($target);
        $team = $this->collection([['label' => 'Shelter', 'type' => 'reference', 'collection_id' => $target->id, 'multiple' => true], ['label' => 'Info', 'type' => 'link']], 'Teams');
        [, $shelter,$info] = array_column($team->live['fields'], 'id');
        $page = Post::factory()->create();
        $party = $this->item($team, [$shelter => [$hut->id], $info => ['post_id' => $page->id]]);
        $this->assertTrue(Catalog::referencesPost($page->id));
        $this->rejected(fn () => $this->catalog->withdraw($hut, 2, $this->editor));
        $this->rejected(fn () => $this->catalog->saveItem($team, $party, ['values' => ['title' => 'Other', $shelter => [$party->id]]], 2, $this->editor));
        $this->catalog->withdraw($party, 2, $this->editor);
        $this->assertFalse(Catalog::referencesPost($page->id));
        $this->catalog->archive($hut, 2, $this->editor);
        $this->rejected(fn () => $this->catalog->publish($party, 3, $this->editor));
        $this->rejected(fn () => $this->catalog->archive($target, 2, $this->editor));
        $this->catalog->restore($hut, 3, $this->editor, $hut->versions()->firstOrFail()->id);
        $this->assertNull($hut->archived_at);
        $this->assertNull($hut->live);
    }

    public function test_required_fields_and_deleted_uploads_checked_on_publication_and_listener_failure_rolls_back(): void
    {
        $schema = $this->collection([['type' => 'image', 'label' => 'Image', 'required' => true]]);
        $id = $schema->live['fields'][1]['id'];
        $draft = $this->catalog->saveItem($schema, null, ['values' => ['title' => 'Cabin']], 0, $this->editor);
        $this->rejected(fn () => $this->catalog->publish($draft, 1, $this->editor));
        $image = Upload::create(['key' => str_repeat('b', 20), 'name' => 'Cabin.jpg', 'kind' => 'photo', 'width' => 480, 'height' => 320, 'widths' => [480], 'size' => 123]);
        $draft = $this->catalog->saveItem($schema, $draft, ['values' => ['title' => 'Cabin', $id => ['key' => $image->key, 'alt' => 'Door']]], 1, $this->editor);
        $image->delete();
        $this->rejected(fn () => $this->catalog->publish($draft, 2, $this->editor));
        $image->restore();
        Event::listen(CatalogChanging::class, fn () => Fields::error('Reserved route.'));
        $this->rejected(fn () => $this->catalog->publish($draft, 2, $this->editor));
        $this->assertNull($draft->refresh()->live);
        $this->assertSame(2, $draft->versions()->count());
    }

    public function test_field_values_preserve_types_and_validate_choices_and_urls(): void
    {
        foreach ([
            ['number', '1.250', '1.250', '12e3'],
            ['boolean', '0', false, 'maybe'],
            ['date', '2024-02-29', '2024-02-29', '2025-02-29'],
            ['datetime', '2024-03-02T14:21', '2024-03-02T14:21', 'March'],
            ['link', ['url' => 'https://docs.example.test/'], ['url' => 'https://docs.example.test/'], ['url' => '/page']],
            ['choice', 'A', 'A', 'unknown'],
            ['multi_choice', ['A', 'B'], ['A', 'B'], ['A', 'A']],
        ] as [$type,$input,$expected,$bad]) {
            $fields = [['id' => 'value', 'type' => $type, 'label' => 'Example', 'options' => ['A', 'B']]];
            $this->assertSame($expected, FieldValues::normalize($fields, ['value' => $input], true)['value']);
            $this->rejected(fn () => FieldValues::normalize($fields, ['value' => $bad], true));
        }
    }
}
