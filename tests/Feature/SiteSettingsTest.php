<?php

namespace Tests\Feature;

use App\Blocks\PageLinks;
use App\Models\Post;
use App\Models\SiteSettings;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
    }

    private function changes(): array
    {
        $categories = [];
        foreach (config('site.categories') as $slug => $label) {
            $categories[] = compact('slug', 'label');
        }

        return [
            'revision' => 0, 'name' => 'Field notes', 'tagline' => 'Days outside',
            'accent_light' => '#144933', 'accent_dark' => '#90eaba',
            'description' => 'Stories from the hills', 'preview_key' => null,
            'categories' => $categories, 'social' => [['label' => 'Club', 'url' => 'https://club.example.test/']],
        ];
    }

    public function test_defaults_and_editor_only_settings(): void
    {
        $this->get('/')->assertOk()->assertSee(config('site.name'))->assertSee(config('site.tagline'));
        $this->get('/admin/settings')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/settings')->assertForbidden();
        $this->put('/admin/settings', $this->changes())->assertForbidden();
        $this->actingAs($this->editor)->get('/admin/settings')->assertOk()->assertSee(config('site.name'))->assertSee('Changes go live as soon as you save.');
        $this->assertSame(config('site.categories'), SiteSettings::categories());
        $this->assertNull(SiteSettings::previewKey());
    }

    public function test_settings_go_live_together_without_affecting_editors_or_cached_configuration(): void
    {
        $data = $this->changes();
        $data['categories'][0]['label'] = 'High peaks';
        array_unshift($data['categories'], ['slug' => 'canoes', 'label' => 'Paddling']);
        $key = str_repeat('a', 20);
        Upload::create(['key' => $key, 'kind' => 'photo', 'widths' => [320, 960], 'name' => 'test.webp', 'size' => 234, 'user_id' => $this->editor->id]);
        $this->actingAs($this->editor)->put('/admin/settings', array_replace($data, ['preview_key' => $key, 'editors' => []]))
            ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();
        $this->assertSame(['writer'], config('site.editors'));
        $this->assertArrayNotHasKey('canoes', config('site.categories'));
        $this->get('/')->assertOk()->assertSee('Field notes')->assertSee('Days outside')->assertSee('Stories from the hills')
            ->assertSee('#144933')->assertSee('#90eaba')->assertSee('https://club.example.test/')
            ->assertSee("/media/{$key}/960.webp")->assertSeeInOrder(['Paddling', 'High peaks']);
        $this->assertTrue(SiteSettings::usesUpload($key));
        $photo = Upload::where('key', $key)->firstOrFail();
        $this->get('/admin/media/'.$photo->id)->assertOk()->assertSee('Default preview image');
        $this->delete('/admin/media/'.$photo->id, ['confirm' => '1', 'history' => '1'])->assertSessionHasErrors('media');
        $this->assertFalse($photo->refresh()->trashed());
        $this->get('/14ers')->assertOk()->assertSee('High peaks');
        $this->get('/canoes')->assertOk()->assertSee('Paddling');
        Post::factory()->create(['categories' => ['canoes']]);
        $this->get('/sitemap.xml')->assertSee('/canoes</loc>', false);
        $this->assertContains('category-canoes', array_column(PageLinks::choices(), 'id'));
        $this->post('/admin/pages', ['title' => 'Trip', 'summary' => 'Intro', 'page_path' => '/canoes/guide'])->assertSessionHasErrors('page_path');
        $this->post('/admin/posts', ['title' => 'Trip', 'summary' => 'Intro', 'happened_on' => '2026-05-01', 'categories' => ['canoes']])->assertSessionHasNoErrors();
        $this->put('/admin/settings', $this->changes())->assertSessionHasErrors('revision');
        $this->assertTrue(SiteSettings::usesUpload($key));
    }

    public function test_each_page_saves_its_own_fields_and_keeps_the_rest(): void
    {
        $this->actingAs($this->editor);
        $this->put('/admin/settings', $this->changes())->assertSessionHasNoErrors();
        $before = SiteSettings::read();
        $this->from('/admin/settings/colors')->put('/admin/settings', ['revision' => 1, 'palette' => 'plum', 'accent_light' => '#144933', 'accent_dark' => '#90eaba'])
            ->assertRedirect('/admin/settings/colors')->assertSessionHasNoErrors();
        $this->assertEquals(['revision' => 2, 'palette' => 'plum'] + $before, SiteSettings::read());

        // Removing every row sends an empty field. Social links can be empty, and categories can't.
        $this->put('/admin/settings', ['revision' => 2, 'categories' => ''])->assertSessionHasErrors(['categories' => 'Keep at least one category so editors can create posts.']);
        $this->put('/admin/settings', ['revision' => 2, 'social' => ''])->assertSessionHasNoErrors();
        $this->assertEquals(['revision' => 3, 'palette' => 'plum', 'social' => []] + $before, SiteSettings::read());
        $this->put('/admin/settings', ['revision' => 3, 'name' => ''])->assertSessionHasErrors('name');
    }

    public function test_invalid_colors_links_addresses_and_non_photo_previews_fail_without_partial_writes(): void
    {
        $this->actingAs($this->editor);
        $key = str_repeat('b', 20);
        Upload::create(['key' => $key, 'kind' => 'file', 'name' => 'test.txt', 'size' => 8, 'user_id' => $this->editor->id]);
        $this->put('/admin/settings', array_replace($this->changes(), [
            'accent_light' => '#ffffff', 'accent_dark' => '#000000',
            'social' => [['label' => 'Club', 'url' => 'http://club.example.test']],
        ]))->assertSessionHasErrors(['accent_light', 'accent_dark', 'social.0.url']);
        $this->put('/admin/settings', array_replace($this->changes(), ['accent_dark' => 'var(--primary)']))->assertSessionHasErrors('accent_dark');
        $this->put('/admin/settings', array_replace($this->changes(), ['preview_key' => $key]))->assertSessionHasErrors('preview_key');
        $page = Post::factory()->create(['page_path' => '/old']);
        $page->forceFill(['page_path' => '/now'])->save();
        $page->saveDetails(['title' => 'Page', 'summary' => 'Notes', 'page_path' => '/future/route'], 0);
        Route::get('/special', fn () => 'Built in');
        foreach (['admin', 'blog', 'old', 'now', 'future', 'login', 'up', 'special'] as $slug) {
            $data = $this->changes();
            $data['categories'][] = ['slug' => $slug, 'label' => 'Taken'];
            $this->put('/admin/settings', $data)->assertSessionHasErrors('categories');
        }
        $this->assertDatabaseHas('site_settings', ['id' => 1, 'revision' => 0]);
    }

    public function test_removal_checks_live_and_draft_assignments_links_and_nested_lists(): void
    {
        $this->actingAs($this->editor);
        $data = $this->changes();
        unset($data['categories'][3]);
        $data['categories'] = array_values($data['categories']);
        $post = Post::factory()->create(['categories' => ['skiing']]);
        $this->put('/admin/settings', $data)->assertSessionHasErrors('categories');
        $post->forceFill(['categories' => ['14ers'], 'draft_details' => ['categories' => ['skiing']]])->save();
        $this->put('/admin/settings', $data)->assertSessionHasErrors('categories');
        $post->forceFill(['draft_details' => null, 'draft' => [['type' => 'Markdown', 'props' => ['id' => 'm', 'text' => '[Snow](page:category-skiing)']]]])->save();
        $this->put('/admin/settings', $data)->assertSessionHasErrors('categories');
        $post->saveDraft([['type' => 'Section', 'props' => ['id' => 's', 'content' => [
            ['type' => 'CategoryPosts', 'props' => ['id' => 'snow', 'category' => 'skiing']],
        ]]]], '<div data-trip-list="snow"></div>', 0);
        $post->publish($this->editor);
        $post->saveDraft([], '', 1);
        $this->put('/admin/settings', $data)->assertSessionHasErrors('categories');
        $post->publish($this->editor);
        $this->put('/admin/settings', $data)->assertSessionHasNoErrors();
        $this->get('/skiing')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/skiing</loc>', false);
        $this->assertSame(1, DB::table('site_settings')->value('revision'));
    }

    public function test_an_older_version_with_a_removed_category_cannot_be_republished(): void
    {
        $this->actingAs($this->editor);
        $post = Post::factory()->create(['categories' => ['skiing']]);
        $post->saveDetails(array_replace($post->details(), ['categories' => ['14ers']]), 0);
        $post->publish($this->editor);
        $snapshot = $post->versions()->reorder('id')->firstOrFail();
        $this->assertSame(['skiing'], $snapshot->details['categories']);
        $data = $this->changes();
        array_splice($data['categories'], 3, 1);
        $this->put('/admin/settings', $data)->assertSessionHasNoErrors();
        $post->restore($snapshot, $this->editor);
        $this->post('/admin/posts/'.$post->slug.'/publish', ['revision' => $post->draft_revision])->assertSessionHasErrors('categories');
        $this->assertSame(['14ers'], $post->refresh()->categories);
    }

    public function test_hidden_menu_entries_protect_categories_until_removed(): void
    {
        $this->actingAs($this->editor);
        $data = $this->changes();
        $first = array_shift($data['categories']);
        $entry = ['target' => 'category-'.$first['slug'], 'label' => $first['label'], 'hidden' => true];
        $this->putJson('/admin/menus', ['revision' => 0, 'header' => [$entry], 'footer' => []])->assertOk();
        $this->put('/admin/settings', $data)->assertSessionHasErrors('categories');
        $this->putJson('/admin/menus', ['revision' => 1, 'header' => [], 'footer' => []])->assertOk();
        $this->put('/admin/settings', $data)->assertSessionHasNoErrors();
        $this->putJson('/admin/menus', ['revision' => 2, 'header' => [$entry], 'footer' => []])->assertUnprocessable();
    }

    public function test_palette_applies_to_public_and_editor_surfaces_with_legacy_colors_preserved(): void
    {
        $trip = Post::factory()->create();
        $this->actingAs($this->editor);
        $this->put('/admin/settings', ['palette' => 'invented'] + $this->changes())->assertSessionHasErrors('palette');
        $this->put('/admin/settings', ['palette' => 'orchid'] + $this->changes())->assertSessionHasNoErrors();
        foreach (['/', '/admin/settings', route('admin.posts.editor', $trip)] as $path) {
            $this->get($path)->assertOk()->assertSee('data-accent="orchid"', false)->assertSee('prefers-color-scheme: dark')->assertSee('--primary: var(--ui-heading)', false);
        }
        $this->assertSame('#144933', SiteSettings::read()['accent_light']);
    }
}
