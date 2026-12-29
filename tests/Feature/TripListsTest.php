<?php

namespace Tests\Feature;

use App\Blocks\BlockHtml;
use App\Blocks\BlockTree;
use App\Blocks\TripLists;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class TripListsTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Post $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->source = Post::factory()->draft()->create(['title' => 'Story', 'categories' => ['backpacking', '14ers']]);
    }

    private function block(string $type, array $props = []): array
    {
        return ['type' => $type, 'props' => $props + ['id' => 'list1', 'heading' => 'More trips']];
    }

    private function draft(array $block): void
    {
        $this->actingAs($this->editor)->putJson('/admin/posts/story/draft', [
            'blocks' => [$block],
            'revision' => $this->source->refresh()->draft_revision,
            'html' => '<div class="post-body"><div data-trip-list="list1"></div></div>',
        ])->assertOk();
        $this->source->refresh();
    }

    public function test_latest_trips_change_without_saving_again_and_never_leak_drafts_or_pages(): void
    {
        $this->draft($this->block('LatestPosts', ['limit' => '2']));
        $this->source->publish($this->editor);
        $this->get('/blog/story')->assertOk()->assertDontSee('More trips');
        Post::factory()->create(['title' => 'Old walk', 'happened_on' => '2025-01-01']);
        $middle = Post::factory()->create(['title' => 'Middle walk', 'happened_on' => '2025-03-01']);
        $new = Post::factory()->create(['title' => 'New walk', 'happened_on' => '2025-05-01']);
        Post::factory()->draft()->create(['title' => 'Private walk']);
        Post::factory()->create(['title' => 'Standalone', 'page_path' => '/standalone']);
        $this->get('/blog/story')->assertSeeInOrder(['More trips', 'New walk', 'Middle walk'])
            ->assertDontSee('Private walk')->assertDontSee('Standalone')->assertDontSee('Old walk')
            ->assertDontSee('data-trip-list')->assertSee('/blog/new-walk');
        $new->withdraw();
        $middle->update(['title' => 'Changed walk']);
        $this->get('/blog/story')->assertSeeInOrder(['Changed walk', 'Old walk'])->assertDontSee('New walk');
    }

    public function test_versions_and_previews_use_their_own_filters_inside_nested_slots(): void
    {
        Post::factory()->create(['title' => 'Ridge', 'categories' => ['14ers']]);
        Post::factory()->create(['title' => 'Camp', 'categories' => ['backpacking']]);
        Post::factory()->create(['title' => 'Snow', 'categories' => ['skiing']]);
        $this->draft($this->block('Section', ['id' => 'wrap', 'content' => [$this->block('CategoryPosts', ['category' => 'skiing'])]]));
        $this->source->publish($this->editor);
        $version = $this->source->versions()->sole();
        $this->draft($this->block('RelatedPosts'));
        $this->get('/blog/story')->assertSee('Snow')->assertDontSee('Ridge');
        $this->get('/blog/story?draft=1')->assertSee('Ridge')->assertSee('Camp')->assertDontSee('Snow');
        $this->source->publish($this->editor);
        $this->get('/admin/posts/story/versions/'.$version->id)->assertSee('Snow')->assertDontSee('Camp');
        $this->source->restore($version, $this->editor);
        $this->get('/blog/story?draft=1')->assertSee('Snow')->assertDontSee('Camp');
        $this->get('/blog/story')->assertSee('Camp')->assertDontSee('Snow');
    }

    public function test_selected_trips_keep_order_protect_targets_and_survive_refresh(): void
    {
        $first = Post::factory()->create(['title' => 'First walk']);
        $second = Post::factory()->create(['title' => 'Next walk']);
        $this->draft($this->block('FeaturedTrips', ['trips' => [(string) $first->id, (string) $second->id], 'heading' => '<b>Picks</b>']));
        $this->source->publish($this->editor);
        $this->assertSame(1, $first->incoming()->count());
        $this->get('/blog/story')->assertSeeInOrder(['<b>Picks</b>', 'First walk', 'Next walk'])->assertDontSee('<b>Picks</b>', false);
        $this->post('/admin/posts/first-walk/unpublish')->assertSessionHasErrors('links');
        $version = $this->source->versions()->sole();
        $url = '/admin/posts/story/html/'.$version->id;
        $this->putJson($url, ['html' => '<p>Lost</p>'])->assertUnprocessable();
        $this->putJson($url, ['html' => '<div data-trip-list="list1"></div>'])->assertOk();
        $this->get('/blog/story')->assertSee('First walk');
        $this->draft($this->block('LatestPosts'));
        $this->assertSame(1, $first->incoming()->count());
        $this->source->publish($this->editor);
        $this->assertSame(0, $first->incoming()->count());
        $first->withdraw(delete: true);
        $this->source->restore($version, $this->editor);
        $this->get('/admin/posts/story/edit')->assertSee('Unavailable featured trip');
        $this->post('/admin/posts/story/publish', ['revision' => $this->source->refresh()->draft_revision])->assertSessionHasErrors('links');
    }

    public function test_picker_excludes_pages_drafts_and_the_current_post(): void
    {
        $trip = Post::factory()->create(['title' => 'Waterfall', 'categories' => ['skiing']]);
        Post::factory()->draft()->create();
        Post::factory()->create(['page_path' => '/about']);
        $this->source->publish($this->editor);
        $settings = TripLists::editor($this->source->refresh());
        $this->assertSame(['backpacking', '14ers'], $settings['related']);
        $this->assertSame([(string) $trip->id], array_column($settings['trips'], 'id'));
        $this->assertSame(['skiing'], $settings['trips'][0]['categories']);
    }

    public function test_two_lists_cannot_share_a_marker_across_nested_slots(): void
    {
        $this->actingAs($this->editor)->putJson('/admin/posts/story/draft', [
            'blocks' => [$this->block('LatestPosts'), $this->block('Section', [
                'id' => 'wrap', 'content' => [$this->block('RelatedPosts')],
            ])],
            'revision' => $this->source->refresh()->draft_revision,
            'html' => '<div data-trip-list="list1"></div>',
        ])->assertJsonValidationErrors('blocks');
    }

    public function test_invalid_selections_cannot_be_published_even_when_drafts_can_be_saved(): void
    {
        $draft = Post::factory()->draft()->create();
        $page = Post::factory()->create(['page_path' => '/page']);
        foreach ([$draft->id, $page->id, $this->source->id, 999] as $id) {
            $this->draft($this->block('FeaturedTrips', ['trips' => [(string) $id]]));
            $this->post('/admin/posts/story/publish', ['revision' => $this->source->refresh()->draft_revision])->assertSessionHasErrors('links');
        }
        $this->draft($this->block('CategoryPosts'));
        $this->post('/admin/posts/story/publish', ['revision' => $this->source->refresh()->draft_revision])->assertSessionHasErrors('links');
        $this->assertFalse($this->source->refresh()->isPublished());
    }

    public function test_block_fields_are_bounded_and_reject_malformed_data(): void
    {
        foreach ([
            $this->block('LatestPosts', ['limit' => '999']),
            $this->block('CategoryPosts', ['category' => 'other']),
            $this->block('FeaturedTrips', ['trips' => ['1', '1']]),
            $this->block('FeaturedTrips', ['trips' => ['../bad']]),
            $this->block('FeaturedTrips', ['trips' => array_map('strval', range(1, 13))]),
        ] as $block) {
            try {
                BlockTree::clean([$block]);
                $this->fail('Expected invalid fields to be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function test_repeated_lists_read_each_filter_once_and_only_selected_columns(): void
    {
        $trips = Post::factory()->count(8)->create();
        $blocks = [];
        $html = '';
        foreach (range(1, 4) as $i) {
            $blocks[] = $this->block('LatestPosts', ['id' => 'latest'.$i, 'limit' => '8']);
            $blocks[] = $this->block('FeaturedTrips', ['id' => 'picks'.$i, 'trips' => $trips->pluck('id')->map(fn (int $id) => (string) $id)->all()]);
            $html .= '<div data-trip-list="latest'.$i.'"></div><div data-trip-list="picks'.$i.'"></div>';
        }
        $html = BlockHtml::clean($html);
        DB::enableQueryLog();
        $result = TripLists::render($this->source, $html, BlockTree::clean($blocks));
        $this->assertSame(64, substr_count($result, 'Sample trip'));
        $this->assertCount(2, DB::getQueryLog());
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringNotContainsString('select *', $query['query']);
        }
    }
}
