<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Presentation;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CollectionLayoutEditorTest extends TestCase
{
    use RefreshDatabase;

    private CmsCollection $peaks;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'writer']));
        $this->peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $this->url = route('admin.collections.layout', $this->peaks);
    }

    private function form(int $revision = 0): array
    {
        return [
            'action' => 'save', 'revision' => $revision, 'prefix' => 'summits',
            'bindings' => json_encode([['field' => 'elevation', 'before' => 'Elevation ', 'after' => ' ft', 'card' => true]]),
            'sort' => 'elevation', 'direction' => 'desc', 'limit' => 5, 'filter' => 'elevation', 'operator' => '>=', 'match' => '12000',
        ];
    }

    public function test_saved_draft_previews_selected_published_item_and_filtered_cards_before_publication(): void
    {
        $catalog = app(Catalog::class);
        foreach (['High' => 14300, 'Low' => 9100, 'Private' => 15300] as $title => $elevation) {
            $item = $catalog->saveItem($this->peaks, null, ['values' => compact('title', 'elevation')], 0, auth()->user());
            if ($title === 'Private') {
                continue;
            }
            $catalog->publish($item, 1, auth()->user());
            $sample = $item->id;
        }

        $this->get(route('admin.collections.items', $this->peaks))->assertOk()->assertSee($this->url);
        $this->get($this->url)->assertOk()->assertSee('Connected fields')->assertDontSee('Publish saved layout everywhere');
        $this->post($this->url, ['sample' => $sample] + $this->form())->assertSessionHasNoErrors()->assertRedirect($this->url.'?sample='.$sample);
        $this->get($this->url.'?sample='.$item->id)->assertNotFound();
        $this->get($this->url.'?sample='.$sample)->assertOk()->assertSee('Saved draft')->assertSee('Elevation 9,100 ft')->assertSee('Elevation 14,300 ft')
            ->assertSee('1 of 1 cards')->assertSee('2 published items')->assertDontSee('15,300 ft')->assertSee('Publish saved layout everywhere');
        $this->get('/summits/high')->assertNotFound();
        $this->post($this->url, ['action' => 'publish', 'revision' => 1])->assertSessionHasNoErrors()->assertRedirect($this->url);
        $this->get('/summits/high')->assertOk()->assertSee('Elevation 14,300 ft');
        $this->get($this->url)->assertOk()->assertSee('Load as new draft')->assertDontSee('Publish saved layout everywhere');
    }

    public function test_restoring_an_older_design_requires_current_revision_and_creates_a_private_copy(): void
    {
        $this->post($this->url, $this->form())->assertSessionHasNoErrors();
        $this->post($this->url, ['prefix' => 'mountains'] + $this->form(1))->assertSessionHasNoErrors();
        $this->post($this->url, ['action' => 'publish', 'revision' => 2])->assertSessionHasNoErrors();
        $restore = ['action' => 'restore', 'version' => 1];
        $this->post($this->url, $restore + ['revision' => 2])->assertSessionHasErrors('revision');
        $this->post($this->url, $restore + ['revision' => 3])->assertSessionHasNoErrors();
        $this->assertSame('mountains', Presentation::current($this->peaks->id)['prefix']);
        $this->assertSame('summits', Presentation::current($this->peaks->id, true)['prefix']);
        $this->get($this->url)->assertOk()->assertSee('Version 4')->assertSee('will redirect to /summits/');
    }

    public function test_live_page_impact_and_the_editor_are_confined_to_the_current_site(): void
    {
        $page = Post::factory()->create(['title' => 'Mountain index']);
        DB::table('cms_list_uses')->insert(['collection_id' => $this->peaks->id, 'site_id' => Site::currentId(), 'post_id' => $page->id]);
        $this->get($this->url)->assertOk()->assertSee('1 live page')->assertSee('Mountain index');
        $other = Site::provision('other.example.test', ['writer']);
        $id = $other->run(fn () => CmsCollection::where('system_key', 'peaks')->sole()->id);
        $url = route('admin.collections.layout', $id);
        $this->get($url)->assertNotFound();
        $this->post($url, $this->form())->assertNotFound();
        $this->assertDatabaseCount('cms_designs', 0);
    }

    public function test_a_missing_payload_cannot_clear_connections_and_invalid_fields_stay_private(): void
    {
        $form = $this->form();
        unset($form['bindings']);
        $this->from($this->url)->post($this->url, $form)->assertSessionHasErrors('bindings');
        $this->from($this->url)->post($this->url, ['prefix' => 'not valid'] + $this->form())->assertSessionHasErrors('prefix');
        $this->get($this->url)->assertOk()->assertSee('not valid')->assertSee('Changes weren’t saved.');
        $this->assertDatabaseCount('cms_designs', 0);
    }

    public function test_other_collections_and_unknown_field_ids_are_rejected(): void
    {
        $trips = CmsCollection::where('system_key', 'trips')->sole();
        $this->post($this->url, ['bindings' => '[{"field":"missing"}]'] + $this->form())->assertSessionHasErrors('lines.0.field');
        $this->post($this->url, $this->form())->assertSessionHasNoErrors();
        $this->post(route('admin.collections.layout', $trips), ['action' => 'restore', 'revision' => 0, 'version' => 1])->assertNotFound();
        $this->assertFalse(Presentation::designs($trips->id)->exists());
    }
}
