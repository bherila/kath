<?php

namespace Tests\Feature;

use App\Layouts\LayoutLibrary;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutLibraryTest extends TestCase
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

    private function save(LayoutPart $part, array $nodes): void
    {
        $this->put(route('admin.components.update', $part), ['revision' => $part->revision, 'name' => $part->name, 'nodes' => $nodes])
            ->assertSessionHasNoErrors()->assertRedirect();
        $part->refresh();
    }

    private function publish(LayoutPart $part): void
    {
        $this->post(route('admin.components.publish', $part), ['revision' => $part->revision, 'impact' => LayoutLibrary::review($part)['impact']])
            ->assertSessionHasNoErrors()->assertRedirect();
        $part->refresh();
    }

    public function test_a_shared_header_changes_only_after_review_and_publishing_and_restore_keeps_history(): void
    {
        $page = Post::factory()->create(['page_path' => '/field-notes']);
        $header = LayoutPart::where('code', 'header')->firstOrFail();
        $this->actingAs(User::factory()->create())->get('/admin/components')->assertForbidden();
        $this->get(route('admin.components.edit', $header))->assertForbidden();
        $this->actingAs($this->editor)->get('/admin/components')->assertOk()->assertSee('Header');
        $this->get(route('admin.posts.edit', $page))->assertOk()->assertSee(route('admin.components.edit', $header));
        $this->save($header, [...$header->draft, ['kind' => 'text', 'text' => 'Opening weekend']]);
        $this->get('/')->assertOk()->assertDontSee('Opening weekend');
        $this->get(route('admin.components.edit', $header))->assertOk()->assertSee('Opening weekend')->assertSee('/field-notes')->assertSee('Add link');
        $this->post(route('admin.components.publish', $header), ['revision' => $header->revision, 'impact' => str_repeat('0', 64)])->assertSessionHasErrors('impact');
        $this->publish($header);
        foreach (['/', '/field-notes', '/blog', '/contact'] as $url) {
            $this->get($url)->assertOk()->assertSee('Opening weekend');
        }
        $this->get('/admin/components')->assertDontSee('Opening weekend');
        $this->post(route('admin.components.restore', [$header, $header->history()->oldest('id')->firstOrFail()->id]), ['revision' => $header->revision])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Opening weekend');
        $this->publish($header->refresh());
        $this->get('/')->assertDontSee('Opening weekend');
    }

    public function test_template_shortcuts_follow_the_selected_design_and_menu_publishing_keeps_design_drafts_private(): void
    {
        $this->actingAs($this->editor);
        $page = Post::factory()->create(['page_path' => '/guide']);
        $minimal = LayoutLibrary::create('template', 'Minimal');
        $this->save($minimal, [['kind' => 'content']]);
        $this->publish($minimal);
        $default = LayoutPart::where('code', 'default')->firstOrFail();
        $this->get(route('admin.posts.edit', $page))->assertOk()->assertSeeInOrder([
            'data-template=""', route('admin.components.edit', $default), 'target="_blank" rel="noopener"',
            'data-template="'.$minimal->id.'"', route('admin.components.edit', $minimal), 'target="_blank" rel="noopener"',
        ], false);

        $this->save($default, [...$default->draft, ['kind' => 'text', 'text' => 'Unpublished footer']]);
        $this->putJson(route('admin.menus.update'), [
            'header' => [['target' => (string) $page->id, 'label' => 'Guide link', 'hidden' => false]],
            'footer' => [], 'revision' => 0,
        ])->assertOk();
        $this->get(route('admin.components.edit', $default))->assertOk()
            ->assertSee('data-design-width="phone"', false)->assertSee('data-menu-locked', false)
            ->assertSee('data-discard-menu', false)->assertSee('Publish menus')
            ->assertSeeInOrder(['Published', 'Guide link', 'Saved draft', 'Guide link', 'Unpublished footer']);
        $this->get('/guide')->assertOk()->assertSee('Guide link')->assertDontSee('Unpublished footer');
    }

    public function test_component_nesting_requires_acyclic_site_owned_dependencies_and_protects_live_uses(): void
    {
        $this->actingAs($this->editor);
        $a = LayoutPart::where('code', 'header')->firstOrFail();
        $b = LayoutPart::where('code', 'footer')->firstOrFail();
        $this->save($a, [['kind' => 'part', 'part' => $b->id]]);
        $this->publish($a);
        $this->put(route('admin.components.update', $b), ['revision' => $b->revision, 'name' => 'Loop', 'nodes' => [['kind' => 'part', 'part' => $a->id]]])->assertSessionHasErrors('nodes');
        $this->put(route('admin.components.update', $b), ['revision' => $b->revision, 'name' => 'Missing', 'nodes' => [['kind' => 'part', 'part' => 8888]]])->assertSessionHasErrors('nodes');
        $this->delete(route('admin.components.destroy', $b), ['revision' => $b->revision])->assertSessionHasErrors('uses');
        $this->put(route('admin.components.update', $a), ['revision' => 0, 'name' => 'Stale', 'nodes' => [['kind' => 'brand']]])->assertSessionHasErrors('revision');
    }

    public function test_a_page_can_change_its_template_and_embed_a_shared_component_across_versions(): void
    {
        $this->actingAs($this->editor);
        $this->post('/admin/components', ['kind' => 'component', 'name' => 'Announcement'])->assertSessionHasNoErrors();
        $banner = LayoutPart::where('name', 'Announcement')->firstOrFail();
        $this->save($banner, [['kind' => 'text', 'text' => 'Welcome <script>']]);
        $this->publish($banner);
        $this->post('/admin/components', ['kind' => 'template', 'name' => 'Stripped'])->assertSessionHasNoErrors();
        $template = LayoutPart::where('name', 'Stripped')->firstOrFail();
        $this->put(route('admin.components.update', $template), ['revision' => $template->revision, 'name' => 'Invalid', 'nodes' => [['kind' => 'brand']]])->assertSessionHasErrors('nodes');
        $this->save($template, [['kind' => 'heading', 'text' => 'Specific header'], ['kind' => 'content']]);
        $this->publish($template);
        $page = Post::factory()->create(['page_path' => '/packing']);
        $this->put(route('admin.pages.update', $page), ['template_id' => (string) $template->id, 'revision' => 0] + $page->details())->assertSessionHasNoErrors();
        $this->putJson(route('admin.posts.draft', $page), [
            'blocks' => [['type' => 'SharedPart', 'props' => ['id' => 'x', 'component' => (string) $banner->id]]],
            'revision' => 1, 'html' => '<div data-shared-part="x"></div><div data-shared-part="fake"></div>',
        ])->assertOk();
        $this->get('/packing')->assertDontSee('Specific header')->assertDontSee('Welcome');
        $this->get('/packing?draft=1')->assertSee('Specific header')->assertSee('Welcome <script>');
        $page->publish($this->editor, 2);
        $this->get('/packing')->assertSee('Specific header')->assertDontSee('data-shared-part', false)->assertSee('Welcome <script>')->assertDontSee('Welcome <script>', false);
        $this->get('/')->assertDontSee('Specific header');
        $this->delete(route('admin.components.destroy', $banner), ['revision' => $banner->revision])->assertSessionHasErrors('uses');
        $this->save($banner, [['kind' => 'text', 'text' => 'Revised announcement']]);
        $this->publish($banner);
        $this->get('/packing')->assertSee('Revised announcement')->assertDontSee('Welcome');
    }

    public function test_archived_dependency_blocks_draft_publication_until_explicitly_restored_and_republished(): void
    {
        $this->actingAs($this->editor);
        $banner = LayoutLibrary::create('component', 'Announcement');
        $this->publish($banner);
        $trip = Post::factory()->draft()->create();
        $this->putJson(route('admin.posts.draft', $trip), [
            'blocks' => [['type' => 'SharedPart', 'props' => ['id' => 'here', 'component' => (string) $banner->id]]],
            'revision' => 0, 'html' => '<div data-shared-part="here"></div>',
        ])->assertOk();
        $this->delete(route('admin.components.destroy', $banner), ['revision' => $banner->revision])->assertSessionHasNoErrors();
        $this->post(route('admin.posts.publish', $trip), ['revision' => 1])->assertSessionHasErrors('component');
        $this->get('/admin/components')->assertSee('Restore as draft');
        $this->post('/admin/components/'.$banner->id.'/recover', ['revision' => $banner->revision])->assertSessionHasNoErrors();
        $this->assertNull($banner->refresh()->published);
        $this->post(route('admin.posts.publish', $trip), ['revision' => 1])->assertSessionHasErrors('component');
        $this->publish($banner);
        $this->post(route('admin.posts.publish', $trip), ['revision' => 1])->assertSessionHasNoErrors();
        $this->get($trip->publicPath())->assertSee('Announcement');
    }

    public function test_stale_review_cannot_publish_to_new_pages_and_marker_ids_are_checked(): void
    {
        $this->actingAs($this->editor);
        $header = LayoutPart::where('code', 'header')->firstOrFail();
        $this->save($header, [['kind' => 'text', 'text' => 'New banner']]);
        $impact = LayoutLibrary::review($header)['impact'];
        $trip = Post::factory()->create();
        $this->post(route('admin.components.publish', $header), ['revision' => $header->revision, 'impact' => $impact])->assertSessionHasErrors('impact');
        $this->get($trip->publicPath())->assertDontSee('New banner');
        $this->putJson(route('admin.posts.draft', $trip), [
            'blocks' => [['type' => 'SharedPart', 'props' => ['id' => 'here', 'component' => '9999']]],
            'revision' => 0, 'html' => '<div data-shared-part="here"></div>',
        ])->assertUnprocessable();
    }

    public function test_provisioned_sites_have_their_own_designs_and_cannot_assign_foreign_templates_or_parts(): void
    {
        $this->actingAs($this->editor);
        $header = LayoutPart::where('code', 'header')->firstOrFail();
        $home = LayoutPart::where('code', 'default')->firstOrFail();
        $this->save($header, [['kind' => 'text', 'text' => 'Site one only']]);
        $this->publish($header);

        $second = Site::provision('lake.example.test', ['writer']);
        $second->update(['language' => 'fr']);
        $this->get('https://lake.example.test/')->assertOk()->assertSee('lang="fr"', false)->assertDontSee('Site one only');
        $this->get('https://lake.example.test/admin/components/'.$header->id)->assertNotFound();
        $this->get('https://lake.example.test/admin/settings')->assertOk()->assertSee('https://lake.example.test');
        $local = LayoutPart::where('code', 'header')->firstOrFail();
        $this->assertNotEquals($header->id, $local->id);
        $this->put('https://lake.example.test/admin/components/'.$local->id, [
            'name' => 'Mixed', 'revision' => 0, 'nodes' => [['kind' => 'part', 'part' => $header->id]],
        ])->assertSessionHasErrors('nodes');
        $page = Post::factory()->create(['page_path' => '/guide']);
        $this->put('https://lake.example.test/admin/pages/'.$page->slug, [
            'revision' => 0, 'template_id' => $home->id,
        ] + $page->details())->assertSessionHasErrors('template_id');
        $this->putJson('https://lake.example.test/admin/posts/'.$page->slug.'/draft', [
            'blocks' => [['type' => 'SharedPart', 'props' => ['id' => 'here', 'component' => (string) $header->id]]],
            'revision' => 0, 'html' => '<div data-shared-part="here"></div>',
        ])->assertUnprocessable();
        $this->expectException(QueryException::class);
        $page->forceFill(['template_id' => $home->id])->save();
    }

    public function test_privacy_choices_can_move_out_of_the_footer_and_appear_twice(): void
    {
        $this->actingAs($this->editor);
        $footer = LayoutPart::where('code', 'footer')->sole();
        $this->get('/')->assertSee('<summary class="cursor-pointer py-2 hover:underline">Privacy choices</summary>', false);
        $this->save($footer, [['kind' => 'copyright'], ['kind' => 'privacy', 'open' => '0'], ['kind' => 'privacy', 'open' => '1']]);
        self::assertSame([['kind' => 'copyright'], ['kind' => 'privacy'], ['kind' => 'privacy', 'open' => true]], $footer->draft);
        $this->publish($footer);
        $html = $this->get('/')->assertOk()->getContent();
        self::assertSame(2, substr_count($html, 'data-privacy-choices '));
        self::assertSame(1, substr_count($html, '<h2 class="text-xl font-semibold text-ui-heading">Privacy choices</h2>'));

        $this->save($footer, [['kind' => 'copyright']]);
        $this->get(route('admin.components.edit', $footer))->assertSee('Readers can no longer change their privacy choices here');
        $this->publish($footer);
        $this->get('/')->assertOk()->assertDontSee('Privacy choices');
    }

    public function test_an_upgrade_adds_privacy_choices_once_to_each_live_footer(): void
    {
        $upgrade = require database_path('migrations/2027_01_20_000000_place_privacy_choices.php');
        $upgrade->down();
        $footer = LayoutPart::where('code', 'footer')->sole();
        $default = LayoutPart::where('code', 'default')->sole();
        self::assertNotContains('privacy', array_column($footer->published, 'kind'));
        $footer->forceFill(['draft' => [['kind' => 'text', 'text' => 'Not live yet']]])->save();
        $plain = LayoutPart::forceCreate(['kind' => 'template', 'name' => 'Plain', 'draft' => [['kind' => 'content']], 'published' => [['kind' => 'content']]]);
        $shared = $default->only(['draft', 'published']);

        $upgrade->up();
        self::assertSame(['kind' => 'privacy'], last($footer->fresh()->published));
        self::assertSame([['kind' => 'text', 'text' => 'Not live yet'], ['kind' => 'privacy']], $footer->fresh()->draft);
        self::assertSame($shared, $default->fresh()->only(['draft', 'published']));
        self::assertSame([['kind' => 'content'], ['kind' => 'privacy']], $plain->fresh()->published);
        $upgrade->up();
        self::assertCount(1, array_keys(array_column($footer->fresh()->published, 'kind'), 'privacy'));
        self::assertCount(2, $plain->fresh()->published);
    }
}
