<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\ImportPlan;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TripRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_named_peaks_have_separate_histories_and_renames_follow_publication(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($user = User::factory()->create(['oauth_subject' => 'writer']));
        $catalog = app(Catalog::class);
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $selected = [];
        foreach ([14000, 14234, 13999] as $feet) {
            $peak = $catalog->saveItem($peaks, null, ['slug' => 'peak-'.$feet, 'values' => ['title' => 'Twin', 'elevation' => $feet]], 0, $user);
            $catalog->publish($peak, $peak->revision, $user);
            $selected[] = $peak;
        }
        $this->post('/admin/posts', ['title' => 'A walk', 'categories' => ['14ers'], 'summary' => 'A hike', 'happened_on' => '2026-01-02',
            'schema_revision' => 1, 'complete' => 1, 'extra' => ['peaks' => array_column($selected, 'id')]])->assertSessionHasNoErrors()->assertRedirect();
        $trip = Post::sole();
        $this->assertNull(CmsItem::where('post_id', $trip->id)->sole()->live);
        $this->get('/14ers')->assertDontSee('Twin');
        $trip->publish($user, 0);
        $this->get('/14ers')->assertSee('Climbed so far: 2')->assertSeeInOrder(['14,234', '14,000'])->assertDontSee('13,999');
        $this->get('/blog/a-walk')->assertSee('13,999');
        $first = $selected[0];
        $first = $catalog->saveItem($peaks, $first, ['values' => ['title' => 'Renamed', 'elevation' => 14000]], $first->revision, $user);
        $this->get('/14ers')->assertDontSee('Renamed');
        $catalog->publish($first, $first->revision, $user);
        $this->get('/14ers')->assertSee('Renamed');
        $this->get('/blog/a-walk')->assertSee('Renamed');
        try {
            $catalog->archive($first, $first->revision, $user);
            $this->fail('Referenced peak was archived');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('A walk', $e->getMessage());
        }
        $trip->withdraw();
        $this->get('/14ers')->assertDontSee('Renamed');
        $catalog->archive($first, $first->revision, $user);
        $this->expectException(ValidationException::class);
        $trip->publish($user, $trip->fresh()->draft_revision);
    }

    public function test_import_preview_cannot_round_a_peak_across_the_fourteener_threshold(): void
    {
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($editor = User::factory()->create(['oauth_subject' => 'writer']));
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $this->expectException(ValidationException::class);
        app(ImportPlan::class)->preview($peaks, [['values' => ['title' => 'Ridge', 'elevation' => '13999.99']]], $editor);
    }

    public function test_partial_forms_and_stale_schema_cannot_replace_trip_values(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'writer']));
        $form = ['title' => 'Ridge', 'categories' => ['14ers'], 'summary' => 'A hike', 'happened_on' => '2026-01-02', 'schema_revision' => 1];
        $this->post('/admin/posts', $form)->assertSessionHasErrors('complete');
        $this->assertSame(0, Post::count());
        $this->post('/admin/posts', $form + ['complete' => 1])->assertSessionHasNoErrors();
        $trip = Post::sole();
        $this->get(route('admin.posts.edit', $trip))->assertOk()->assertSee('name="complete"', false);
        $form['title'] = 'Changed';
        $form['revision'] = 0;
        $this->put(route('admin.posts.update', $trip), $form)->assertSessionHasErrors('complete');
        $form['schema_revision'] = 7;
        $this->put(route('admin.posts.update', $trip), $form + ['complete' => 1])->assertSessionHasErrors('extra');
        $this->assertSame('Ridge', $trip->fresh()->draftCopy()->title);
    }
}
