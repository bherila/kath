<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Presentation;
use App\Collections\TripRecords;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\SiteSettings;
use App\Models\User;
use App\View\Tags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagsTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->actingAs($this->editor);
    }

    private function peak(string $name): CmsItem
    {
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $item = app(Catalog::class)->saveItem($peaks, null, ['values' => ['title' => $name, 'elevation' => 14271]], 0, $this->editor);
        app(Catalog::class)->publish($item, $item->revision, $this->editor);

        return $item->fresh();
    }

    private function trip(array $attributes = []): Post
    {
        $post = Post::factory()->draft()->create($attributes + ['title' => 'First snow', 'happened_on' => '2026-11-07', 'categories' => ['14ers']]);
        $post->forceFill(['collection_values' => ['peaks' => [$this->peak('Q & <b>Peak</b>')->id]]])->save();

        return $post;
    }

    private function draft(Post $post, string $text): void
    {
        $this->put(route('admin.posts.draft', $post), [
            'blocks' => [['type' => 'Markdown', 'props' => ['id' => 'text', 'text' => $text]], ['type' => 'LatestPosts', 'props' => ['id' => 'list', 'heading' => 'After {title}', 'limit' => '4']]],
            'html' => '<div class="post-body"><p>'.$text.'</p><div data-trip-list="list"></div></div>', 'revision' => $post->fresh()->draft_revision,
        ])->assertOk();
    }

    public function test_a_story_shows_current_values_and_keeps_only_ids(): void
    {
        Post::factory()->create(['title' => 'Other {title}', 'summary' => 'Seen on {happened_on}', 'happened_on' => '2026-10-01']);
        $post = $this->trip(['summary' => '{peaks} on {happened_on}']);
        $this->draft($post, '{title} at {peaks}, {categories}. {site.climbed} so far for {site.name}. Not {a tag}.');
        $post->fresh()->publish($this->editor);
        self::assertStringContainsString('{peaks}', $post->fresh()->html);

        $this->get($post->publicPath())->assertOk()
            ->assertSee('First snow at Q &amp; &lt;b&gt;Peak&lt;/b&gt;, 14ers. 1 so far for '.SiteSettings::read()['name'].'. Not {a tag}.', false)
            ->assertSee('<p class="lead">Q &amp; &lt;b&gt;Peak&lt;/b&gt; on Nov 7, 2026</p>', false)
            ->assertSee('<meta name="description" content="Q &amp; &lt;b&gt;Peak&lt;/b&gt; on Nov 7, 2026">', false)
            ->assertSee('After First snow')
            // The other trip's own title is not read as a tag, and its summary uses its own date.
            ->assertSee('Other {title}')->assertSee('Seen on Oct 1, 2026');
        $this->get('/blog')->assertSee('Q & <b>Peak</b> on Nov 7, 2026');

        $peak = CmsItem::whereKey($post->fresh()->collection_values['peaks'])->sole();
        app(Catalog::class)->saveItem($peak->collection, $peak, ['slug' => $peak->slug, 'values' => ['title' => 'Quandary', 'elevation' => 14271]], $peak->revision, $this->editor);
        app(Catalog::class)->publish($peak->fresh(), $peak->fresh()->revision, $this->editor);
        $this->get($post->publicPath())->assertSee('First snow at Quandary, 14ers.');
    }

    public function test_the_review_page_lists_fields_that_are_empty(): void
    {
        $post = $this->trip();
        $post->forceFill(['collection_values' => []])->save();
        $this->draft($post, '{peaks} and {title} and {f_01k0000000000000000000000a} and {other}');
        $this->get(route('admin.posts.review', $post))->assertOk()->assertSee('Empty fields · Peaks, A removed field.');
        $this->get($post->publicPath().'?draft=1')->assertSee('<p> and First snow and  and {other}</p>', false);
        $this->draft($post, 'Plain');
        $this->get(route('admin.posts.review', $post))->assertDontSee('Empty fields');
    }

    public function test_search_text_and_the_trips_collection_use_the_summary_as_readers_see_it(): void
    {
        $post = $this->trip(['summary' => 'Up {peaks}']);
        $post->forceFill(['seo' => ['title' => '{title} · {happened_on} · {f_01k0000000000000000000000a}', 'description' => 'By {site.name} {really}']])->save();
        $post->publish($this->editor);
        $name = SiteSettings::read()['name'];
        $this->get($post->publicPath())->assertSee('<title>First snow · Nov 7, 2026 · '.$name.'</title>', false)
            ->assertSee('<meta name="description" content="By '.$name.' {really}">', false);

        $trips = TripRecords::trips();
        $item = CmsItem::where('post_id', $post->id)->sole();
        self::assertSame('Up {peaks}', $item->live['values']['summary']);
        self::assertSame('Up Q & Peak', Tags::itemValues($trips, $item, ['summary'])['summary']);
        self::assertSame(['peaks' => 'Q & <b>Peak</b>'], Tags::itemValues($trips, $item, ['peaks', 'unknown']));
    }

    public function test_shared_designs_and_settings_use_site_tags_and_the_page_title(): void
    {
        LayoutPart::where('code', 'footer')->sole()->forceFill(['published' => [['kind' => 'heading', 'text' => 'More from {site.name}'], ['kind' => 'text', 'text' => 'You read {page.title}. {title}']]])->save();
        $part = LayoutPart::forceCreate(['kind' => 'component', 'name' => 'Note', 'draft' => [], 'published' => [['kind' => 'text', 'text' => 'Inside {page.title}']]]);
        $settings = json_decode(DB::table('site_settings')->value('settings') ?? '[]', true);
        DB::table('site_settings')->update(['settings' => json_encode(['tagline' => 'By {site.name}, {site.climbed} climbed'] + $settings)]);
        $page = Post::factory()->create(['page_path' => '/gear', 'title' => 'Packing <list>']);
        $page->forceFill(['draft' => [['type' => 'SharedPart', 'props' => ['id' => 'note', 'component' => (string) $part->id]]], 'draft_html' => '<div data-shared-part="note"></div><p>{page.title}</p>'])->save();
        $page->publish($this->editor);

        $this->app->forgetScopedInstances();
        $name = SiteSettings::read()['name'];
        $this->get('/gear')->assertOk()->assertSee("More from $name")->assertSee('You read Packing <list>. {title}')->assertSee('Inside Packing <list>')
            ->assertSee('<p>Packing &lt;list&gt;</p>', false);
        $this->get('/')->assertSee("By $name, 0 climbed");
        $this->get(route('admin.components.edit', $part))->assertSee('Inside Page title')->assertSee('data-tag-set="design"', false);
    }

    public function test_collection_patterns_accept_ids_names_and_site_tags(): void
    {
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $peak = $this->peak('Quandary');
        $save = fn (string $title) => $this->post(route('admin.collections.layout.write', $peaks), [
            'action' => 'save', 'revision' => Presentation::designs($peaks->id)->max('revision') ?? 0, 'prefix' => 'peaks', 'sort' => 'title', 'direction' => 'asc', 'limit' => '20',
            'bindings' => json_encode([['field' => 'elevation', 'card' => true]]), 'meta' => ['title' => $title],
        ]);
        $save('{title} · {Elevation} · {site.name} · {14ers climbed}')->assertSessionHasNoErrors();
        $design = json_decode(Presentation::designs($peaks->id)->orderByDesc('revision')->value('design'), true);
        self::assertSame('{title} · {elevation} · {site.name} · {site.climbed}', $design['meta']['title']);
        $this->get(route('admin.collections.layout', $peaks))->assertSee('{Name} · {Elevation} · {Site name} · {14ers climbed}')
            ->assertSee('"label":"Elevation","group":"Peaks","value":"14,271"', false);
        $save('{happened_on}')->assertSessionHasErrors();
    }

    public function test_every_editor_offers_the_fields_that_work_there(): void
    {
        $post = $this->trip();
        $page = Post::factory()->create(['page_path' => '/gear', 'title' => 'Gear']);
        $ids = fn (array $choices) => array_column($choices, 'id');
        self::assertSame(['title', 'summary', 'happened_on', 'categories', 'peaks', 'site.name', 'site.climbed'], $ids(Tags::post($post)));
        self::assertNotContains('summary', $ids(Tags::post($post, ['summary'])));
        self::assertSame(['page.title', 'site.name', 'site.climbed'], $ids(Tags::post($page)));
        self::assertSame('Gear', Tags::post($page)[0]['value']);

        $this->get(route('admin.posts.editor', $post))->assertOk()->assertSee('"id":"happened_on","label":"Trip date","group":"This trip","value":"Nov 7, 2026"', false);
        $this->get(route('admin.posts.edit', $post))->assertOk()->assertSee('data-tag-set="summary"', false)->assertSee('data-tag-set="details"', false);
        $this->get(route('admin.settings.show', 'sharing'))->assertOk()->assertSee('data-tags="titles"', false)->assertSee('data-tags="site"', false);
    }
}
