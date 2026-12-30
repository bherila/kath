<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CollectionChoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Catalog $catalog;

    private CmsCollection $peaks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($this->editor = User::factory()->create(['oauth_subject' => 'writer']));
        $this->catalog = app(Catalog::class);
        $this->peaks = CmsCollection::where('system_key', 'peaks')->sole();
    }

    private function mountain(int $feet): CmsItem
    {
        $item = $this->catalog->saveItem($this->peaks, null, ['slug' => 'twin-'.$feet, 'values' => ['title' => 'Twin', 'elevation' => $feet]], 0, $this->editor);
        $this->catalog->publish($item, 1, $this->editor);

        return $item;
    }

    private function trip(string $title, CmsItem $peak): Post
    {
        $this->post('/admin/posts', [
            'title' => $title, 'summary' => 'Trip notes', 'categories' => ['14ers'], 'happened_on' => '2026-01-02',
            'schema_revision' => 1, 'extra' => ['peaks' => [$peak->id]],
        ])->assertSessionHasNoErrors();

        return Post::where('title', $title)->sole();
    }

    public function test_archived_relationship_stays_selected_until_deliberately_removed_and_peak_names_are_distinct(): void
    {
        $a = $this->mountain(14001);
        $b = $this->mountain(14111);
        $trip = $this->trip('In progress', $a);
        $url = route('admin.posts.edit', $trip);
        $this->get($url)->assertOk()->assertSee("Twin · 14,001 ft · #$a->id")->assertSee("Twin · 14,111 ft · #$b->id");
        $this->catalog->archive($a, $a->revision, $this->editor);
        $html = $this->get($url)->assertOk()->assertSee("Unavailable #$a->id")->getContent();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $selected = $document->querySelector('input[name="extra[peaks][]"][checked]');
        $this->assertSame((string) $a->id, $selected?->getAttribute('value'));
        $payload = ['title' => 'Renamed', 'summary' => 'Trip notes', 'categories' => ['14ers'], 'happened_on' => '2026-01-02', 'schema_revision' => 1, 'revision' => 0];
        $this->put(route('admin.posts.update', $trip), $payload + ['extra' => ['peaks' => [$a->id]]])->assertSessionHasErrors('fields');
        $this->assertSame([$a->id], $trip->refresh()->draftCopy()->collection_values['peaks']);
        $this->put(route('admin.posts.update', $trip), $payload)->assertSessionHasNoErrors();
        $this->assertSame([], $trip->refresh()->draftCopy()->collection_values);
    }

    public function test_incoming_trip_links_are_batched_and_post_usage_has_repair_links(): void
    {
        $peak = $this->mountain(14005);
        foreach (range(1, 5) as $n) {
            $this->trip("Trip $n", $peak)->publish($this->editor, 0);
        }
        DB::enableQueryLog();
        $uses = Catalog::incoming($peak);
        $this->assertCount(5, $uses);
        $this->assertLessThanOrEqual(2, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $post = Post::where('title', 'Trip 1')->sole();
        $draft = ['name' => 'Guides', 'fields' => [Fields::title(), ['label' => 'Read', 'type' => 'post']]];
        $schema = $this->catalog->saveCollection(null, $draft, 0, $this->editor);
        $this->catalog->publish($schema, 1, $this->editor);
        $field = $schema->live['fields'][1]['id'];
        $guide = $this->catalog->saveItem($schema, null, ['values' => ['title' => 'Reference guide', $field => $post->id]], 0, $this->editor);
        $this->get(route('admin.posts.edit', $post))->assertDontSee('Reference guide');
        $this->catalog->publish($guide, 1, $this->editor);
        $this->get(route('admin.posts.edit', $post))->assertSee('Reference guide')->assertSee(route('admin.collections.items.edit', [$schema, $guide]))->assertDontSee('Delete this post');
        $this->catalog->withdraw($guide,2,$this->editor);
        $this->get(route('admin.posts.edit',$post))->assertDontSee('Reference guide')->assertSee('Delete this post');
    }
}
