<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Collections\MetaPattern;
use App\Collections\Presentation;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\SiteSettings;
use App\Models\Upload;
use App\Models\User;
use App\Uploads\PublishedMedia;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PageMetaTest extends TestCase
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

    /** @return array<string, string> The page's title and every meta tag by name */
    private function meta(string $url): array
    {
        $dom = HTMLDocument::createFromString($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR, 'UTF-8');
        $found = ['<title>' => $dom->title];
        foreach ($dom->querySelectorAll('meta[content]') as $tag) {
            $name = $tag->getAttribute('name') ?? $tag->getAttribute('property');
            $this->assertArrayNotHasKey($name, $found);
            $found[$name] = $tag->getAttribute('content');
        }

        return $found;
    }

    private function photo(string $letter): Upload
    {
        return Upload::create(['key' => str_repeat($letter, 20), 'name' => $letter.'.jpg', 'kind' => 'photo', 'width' => 1600, 'height' => 800, 'widths' => [480, 1600], 'size' => 9]);
    }

    private function save(Post $post, array $changes): Post
    {
        $details = array_diff_key($post->refresh()->draftCopy()->details(), ['cover' => 1, 'seo' => 1, 'collection_values' => 1]);
        $this->put(route($post->isPage() ? 'admin.pages.update' : 'admin.posts.update', $post), $changes + ['revision' => $post->draft_revision] + $details)
            ->assertSessionHasNoErrors()->assertRedirect();

        return $post->refresh();
    }

    private function peaks(): array
    {
        $peaks = CmsCollection::where('system_key', 'peaks')->sole();
        $fields = ['name' => 'Peaks', 'fields' => [...$peaks->live['fields'],
            ['id' => 'range', 'label' => 'Range', 'type' => 'text', 'required' => false],
            ['id' => 'photo', 'label' => 'Photo', 'type' => 'image', 'required' => false],
            ['id' => 'map', 'label' => 'Map', 'type' => 'image', 'required' => false],
            ['id' => 'notes', 'label' => 'Notes', 'type' => 'long_text', 'required' => false],
        ]];
        $peaks->forceFill(['draft' => $fields, 'live' => $fields])->save();
        $catalog = app(Catalog::class);
        $items = [];
        foreach ([
            ['title' => 'First & <b>', 'elevation' => 14270, 'range' => 'Example', 'photo' => ['key' => $this->photo('a')->key, 'alt' => 'Ridge'], 'map' => ['key' => $this->photo('b')->key, 'alt' => 'Map'], 'notes' => '**Start** early.'],
            ['title' => 'Second', 'elevation' => 14001],
        ] as $values) {
            $item = $catalog->saveItem($peaks, null, ['values' => $values], 0, $this->editor);
            $catalog->publish($item, 1, $this->editor);
            $items[] = $item;
        }

        return [$peaks, $items];
    }

    private function layout(CmsCollection $collection, array $meta, ?string $prefix = 'peaks', array $lines = [['field' => 'photo'], ['field' => 'elevation', 'after' => ' ft']]): void
    {
        $revision = (int) Presentation::designs($collection->id)->value('revision');
        $this->post(route('admin.collections.layout.write', $collection), [
            'action' => 'save', 'revision' => $revision, 'bindings' => json_encode($lines), 'prefix' => $prefix,
            'sort' => 'title', 'direction' => 'asc', 'limit' => 10, 'meta' => $meta,
        ])->assertSessionHasNoErrors()->assertRedirect();
        app(Presentation::class)->publish($collection, $revision + 1, $this->editor);
    }

    public function test_untouched_pages_keep_their_automatic_metadata(): void
    {
        $post = Post::factory()->create(['title' => 'Snow & ice', 'summary' => 'A cold day.']);
        $head = $this->meta($post->publicPath());
        $this->assertSame('Snow & ice · '.config('site.name'), $head['<title>']);
        $this->assertSame('Snow & ice', $head['og:title']);
        $this->assertSame('A cold day.', $head['description']);
        $this->assertArrayNotHasKey('robots', $head);

        $this->save($post, ['seo' => ['title' => '', 'description' => null, 'site_name' => '1', 'hidden' => '0', 'tags' => '']]);
        $this->assertNull($post->draftCopy()->seo);
        $this->assertFalse($post->hasUnpublishedChanges());
    }

    public function test_a_page_controls_its_title_description_image_and_tags_once_published(): void
    {
        $page = Post::factory()->create(['title' => 'About', 'summary' => 'Who writes this.', 'page_path' => '/about']);
        $image = $this->photo('c');
        $this->save($page, [
            'seo' => ['title' => 'About "us" <now>', 'description' => 'For search', 'site_name' => '0', 'hidden' => '1', 'tags' => "author = Example = Name\n<meta property=\"article:section\" content=\"Notes &amp; news\">"],
            'cover' => ['key' => $image->key, 'alt' => 'A hut', 'focus' => 'center'],
        ]);
        $this->assertSame('About · '.config('site.name'), $this->meta('/about')['<title>']);
        $this->get('/sitemap.xml')->assertSee('/about');
        $this->assertFalse(PublishedMedia::visible($image->key));
        $this->get(route('admin.posts.edit', $page))->assertOk()->assertSee('Share image')->assertSee('author = Example = Name');
        $this->get(route('admin.posts.review', $page))->assertOk()->assertSee('Share image')->assertSee('Hidden from search engines');

        $page->publish($this->editor, $page->draft_revision);
        $head = $this->meta('/about');
        $this->assertSame('About "us" <now>', $head['<title>']);
        $this->assertSame('For search', $head['og:description']);
        $this->assertStringContainsString("/media/{$image->key}/1600.webp", $head['og:image']);
        $this->assertSame('A hut', $head['og:image:alt']);
        $this->assertSame('noindex', $head['robots']);
        $this->assertSame('Example = Name', $head['author']);
        $this->assertSame('Notes & news', $head['article:section']);
        $this->get('/about')->assertSee('<meta property="article:section"', false)->assertSee('<meta name="author"', false)
            ->assertSee('<h1 class="page-title mt-1">About</h1>', false);
        $this->get('/sitemap.xml')->assertDontSee('/about');
        $this->assertTrue(PublishedMedia::visible($image->key));
        $this->delete('/admin/media/'.$image->id, ['confirm' => 1])->assertSessionHasErrors('media');

        // The earlier version still has none of it, and restoring brings that back as a draft.
        $page->restore($page->versions()->reorder('id')->first(), $this->editor);
        $this->assertNull($page->refresh()->draftCopy()->seo);
        $this->assertNotNull($page->seo);
    }

    public function test_reserved_repeated_or_malformed_tags_are_refused(): void
    {
        $page = Post::factory()->create(['page_path' => '/about']);
        $details = array_diff_key($page->details(), ['cover' => 1, 'seo' => 1]) + ['revision' => 0];
        foreach (['description = x', 'OG:Image:width = 4', 'referrer = unsafe-url', '<meta http-equiv="refresh" content="0">', 'author', 'author =', 'a"b = c', "author = A\nAuthor = B", ['author' => 'x']] as $tags) {
            $this->put(route('admin.pages.update', $page), ['seo' => compact('tags')] + $details)->assertSessionHasErrors('seo.tags');
        }
        $this->put(route('admin.pages.update', $page), ['seo' => ['image' => 'x']] + $details)->assertSessionHasErrors('seo');
        $this->assertSame(0, $page->refresh()->draft_revision);
    }

    public function test_items_fill_the_collections_pattern_and_empty_parts_disappear(): void
    {
        [$peaks, [$first, $second]] = $this->peaks();
        $this->layout($peaks, [
            'title' => '{name} · {Elevation} ft · {Range}', 'description' => 'A peak in the {Range} range. It is {Elevation} ft high. {Notes}',
            'image' => 'map', 'site_name' => '1', 'tags' => "place:region = {Range}\nauthor = Example",
        ]);
        $saved = Presentation::current($peaks->id)['meta'];
        $this->assertSame('{title} · {elevation} ft · {range}', $saved['title']);

        $head = $this->meta('/peaks/first-b');
        $this->assertSame('First & <b> · 14,270 ft · Example · '.config('site.name'), $head['<title>']);
        $this->assertSame('A peak in the Example range. It is 14,270 ft high. Start early.', $head['description']);
        $this->assertStringContainsString(str_repeat('b', 20), $head['og:image']);
        $this->assertTrue(PublishedMedia::visible(str_repeat('b', 20))); // The page itself does not show this field.
        $this->assertSame('Example', $head['place:region']);

        $head = $this->meta('/peaks/second');
        $this->assertSame('Second · 14,001 ft', $head['og:title']);
        $this->assertSame('It is 14,001 ft high.', $head['description']);
        $this->assertArrayNotHasKey('place:region', $head);
        $this->assertArrayNotHasKey('og:image', $head);
        $this->assertSame('Example', $head['author']);

        $this->get(route('admin.collections.layout', [$peaks, 'sample' => $first->id]))->assertOk()
            ->assertSee('{Name} · {Elevation} ft · {Range}')->assertSee('First &amp; &lt;b&gt; · 14,270 ft · Example · ', false);
        $this->layout($peaks, ['hidden' => '1']);
        $this->assertSame('noindex', $this->meta('/peaks/second')['robots']);
        $this->get('/sitemap.xml')->assertDontSee('/peaks/second');
        $this->assertSame('First & <b>', $this->meta('/peaks/first-b')['og:title']);
    }

    public function test_patterns_follow_renamed_fields_and_block_their_removal(): void
    {
        [$peaks] = $this->peaks();
        $catalog = app(Catalog::class);
        $this->layout($peaks, ['title' => '{Name}, {Range}']);
        $draft = $peaks->refresh()->draft;
        $draft['fields'][2]['label'] = 'Mountains';
        $catalog->saveCollection($peaks, $draft, $peaks->revision, $this->editor);
        $catalog->publish($peaks, $peaks->refresh()->revision, $this->editor);
        $this->assertSame('First & <b>, Example', $this->meta('/peaks/first-b')['og:title']);
        $this->get(route('admin.collections.layout', $peaks))->assertSee('{Name}, {Mountains}');

        foreach (CmsItem::where('collection_id', $peaks->id)->get() as $item) {
            $values = array_diff_key($item->draft['values'], ['range' => 1]);
            $catalog->saveItem($peaks, $item, ['values' => $values], $item->revision, $this->editor);
            $catalog->publish($item, $item->refresh()->revision, $this->editor);
        }
        $draft = $peaks->refresh()->draft;
        unset($draft['fields'][2]);
        $this->expectExceptionMessage('search and sharing before removing it');
        $draft['fields'] = array_values($draft['fields']);
        $catalog->saveCollection($peaks, $draft, $peaks->revision, $this->editor);
        $catalog->publish($peaks, $peaks->refresh()->revision, $this->editor);
    }

    public function test_unknown_and_unsuitable_fields_are_refused(): void
    {
        [$peaks] = $this->peaks();
        $input = ['action' => 'save', 'revision' => 0, 'bindings' => '[]', 'sort' => 'title', 'direction' => 'asc', 'limit' => 10];
        foreach ([['title' => '{Height}'], ['title' => '{Photo}'], ['tags' => 'author = {Writer}'], ['image' => 'range']] as $meta) {
            $this->post(route('admin.collections.layout.write', $peaks), $input + compact('meta'))->assertSessionHasErrors();
        }
        $this->assertSame(0, Presentation::designs($peaks->id)->count());
    }

    public function test_trips_use_their_collections_pattern_unless_a_trip_has_its_own(): void
    {
        $trips = CmsCollection::where('system_key', 'trips')->sole();
        $this->post('/admin/posts', ['title' => 'Snow day', 'summary' => 'Cold.', 'happened_on' => '2026-11-07', 'categories' => ['skiing'], 'schema_revision' => 1, 'complete' => 1])->assertSessionHasNoErrors();
        $trip = Post::sole();
        $trip->publish($this->editor);
        $legacy = Post::factory()->create(['title' => 'Older']);
        $this->layout($trips, ['title' => '{Name} · {Trip date}', 'site_name' => '0'], null, []);

        $this->assertSame('Snow day · Nov 7, 2026', $this->meta($trip->publicPath())['<title>']);
        $this->assertSame('Older · '.config('site.name'), $this->meta($legacy->publicPath())['<title>']);
        $this->get(route('admin.posts.edit', $trip))->assertOk()->assertSee('placeholder="Snow day · Nov 7, 2026"', false);
        $this->get(route('admin.collections.layout', $trips))->assertOk()->assertSee('Snow day · Nov 7, 2026');

        $this->save($trip, ['seo' => ['title' => 'My own', 'site_name' => '1', 'hidden' => '0']]);
        $trip->publish($this->editor);
        $this->assertSame('My own · '.config('site.name'), $this->meta($trip->publicPath())['<title>']);
        $this->assertSame('Cold.', $this->meta($trip->publicPath())['description']);
    }

    public function test_site_settings_set_the_title_format_and_tags_for_every_public_page(): void
    {
        $settings = ['revision' => 0, 'name' => 'Field {page} notes', 'tagline' => 'Out', 'accent_light' => '#144933', 'accent_dark' => '#90eaba',
            'categories' => [['slug' => 'skiing', 'label' => 'Skiing']], 'title_format' => '{site} | {page}', 'meta_tags' => '<meta name="google-site-verification" content="example-code">'];
        foreach (['{site}', '{page} {page}', '{page} {name}'] as $title_format) {
            $this->put('/admin/settings', compact('title_format') + $settings)->assertSessionHasErrors('title_format');
        }
        $this->put('/admin/settings', $settings)->assertSessionHasNoErrors();
        $head = $this->meta('/contact');
        $this->assertSame('Field {page} notes | Contact', $head['<title>']);
        $this->assertSame('example-code', $head['google-site-verification']);
        $this->assertSame('Field {page} notes', $this->meta('/')['<title>']);
        $this->get('/admin/settings/sharing')->assertSee('google-site-verification = example-code')->assertDontSee('<meta name="google-site-verification"', false);

        // A form without these fields leaves them alone.
        $this->put('/admin/settings', array_diff_key(['revision' => 1] + $settings, ['title_format' => 1, 'meta_tags' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('{site} | {page}', SiteSettings::read()['title_format']);
        $this->assertCount(1, SiteSettings::read()['tags']);
    }

    public function test_a_conflicting_save_keeps_every_choice_to_resolve(): void
    {
        $page = Post::factory()->create(['page_path' => '/about']);
        $details = array_diff_key($page->details(), ['cover' => 1, 'seo' => 1]);
        $this->save($page, ['seo' => ['title' => 'Theirs', 'site_name' => '1']]);
        $this->put(route('admin.pages.update', $page), ['revision' => 0, 'seo' => ['title' => 'Mine', 'site_name' => '0', 'tags' => 'author = Me']] + $details)
            ->assertStatus(409)->assertSee('Search and sharing')->assertSee('name="seo[title]" value="Mine"', false)
            ->assertSee('name="seo[site_name]" value="0"', false)->assertSee('name="seo[tags]" value="author = Me"', false)->assertSee('Theirs');
    }

    public function test_patterns_never_read_a_value_as_another_field(): void
    {
        $this->assertSame('{b}', MetaPattern::fill('{a}', ['a' => '{b}', 'b' => 'secret']));
        $this->assertSame('B — C', MetaPattern::fill('{a} · B — C', []));
        $this->assertSame('', MetaPattern::fill('Only {a}', []));
        $this->assertSame('{Name}', MetaPattern::decode(MetaPattern::encode('{ name }', [Fields::title()]), [Fields::title()]));
    }
}
