<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\SiteMenu;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SiteMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'editor-1']);
    }

    private function link(string $target, string $label = 'Guide', bool $hidden = false): array
    {
        return compact('target', 'label', 'hidden');
    }

    private function save(array $header, array $footer = [], int $revision = 0): TestResponse
    {
        return $this->put('/admin/menus', compact('header', 'footer', 'revision'));
    }

    public function test_default_menus_and_editor_only_writes(): void
    {
        $this->get('/')->assertSee('All posts')->assertSee('Contact')->assertDontSee('Edit posts');
        $this->actingAs(User::factory()->create())->get('/admin/menus')->assertForbidden();
        $this->save([])->assertForbidden();
        $this->actingAs($this->editor)->get('/admin/menus')->assertOk()->assertSee('Phone')->assertSee('Add link');
        $this->putJson('/admin/menus', ['header' => [], 'revision' => 0])->assertUnprocessable();
        $this->putJson('/admin/menus', ['header' => [], 'footer' => [], 'revision' => 0])->assertOk()->assertJson(['published' => true]);
        $this->get('/')->assertSee('Edit posts')->assertDontSee('>Contact</a>', false);
    }

    public function test_published_links_follow_the_live_address_and_block_withdrawal_until_hidden(): void
    {
        $this->actingAs($this->editor);
        $page = Post::factory()->create(['page_path' => '/walk']);
        $link = $this->link((string) $page->id, 'Walk guide');
        $this->save([$this->link('blog', 'Stories'), $link], [$link])->assertSessionHasNoErrors();
        $page->saveDetails(['title' => 'Walk', 'summary' => 'Our trail', 'page_path' => '/trail'], 0);
        $this->get('/')->assertSeeInOrder(['Stories', 'href="/walk"', 'Walk guide'], false)->assertDontSee('href="/trail"', false);
        $page->publish($this->editor);
        $this->get('/')->assertSee('href="/trail"', false);
        $this->get(route('admin.posts.edit', $page))->assertSee('Header menu')->assertSee('Footer menu');
        $this->post(route('admin.posts.unpublish', $page))->assertSessionHasErrors('links');
        $this->delete(route('admin.posts.destroy', $page))->assertSessionHasErrors('links');
        $this->save([], [], 0)->assertSessionHasErrors('revision');
        $this->assertSame([$page->id], SiteMenu::publishedTargetIds());
        $this->save([array_replace($link, ['hidden' => true])], [], 1)->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('Walk guide');
        $this->post(route('admin.posts.unpublish', $page))->assertSessionHasNoErrors();
        $this->save([$link], [], 2)->assertSessionHasErrors('header.0.target');
        $this->get('/admin/menus?page='.$page->id)->assertOk()->assertDontSee('· /trail<', false);
        $this->assertSame([], SiteMenu::publishedTargetIds());
    }

    public function test_external_links_and_categories_cannot_bypass_destination_checks(): void
    {
        $this->actingAs($this->editor);
        foreach (['javascript:alert(1)', '//example.test', 'https://localhost/contact', 'https://user@example.test', 'http://example.test'] as $url) {
            $this->save([['target' => 'external', 'url' => $url, 'label' => 'Outside']])->assertSessionHasErrors();
        }
        foreach (['category-none', 'admin', '999', '01'] as $invalid) {
            $this->save([$this->link($invalid)])->assertSessionHasErrors('header.0.target');
        }
        $this->assertFalse(SiteMenu::usesCategory('skiing'));
        $this->save([$this->link('category-skiing', 'Ski days')], [
            ['target' => 'external', 'url' => 'https://example.test/plan', 'label' => 'Plan trip'],
        ])->assertSessionHasNoErrors();
        $this->assertTrue(SiteMenu::usesCategory('skiing'));
        $this->assertSame(['https://example.test/plan'], SiteMenu::externalLinks());
        $this->get('/')->assertSeeInOrder(['Ski days', 'https://example.test/plan', 'Plan trip']);
    }

    public function test_full_sized_category_defaults_can_be_published_and_health_counts_only_visible_links(): void
    {
        $this->actingAs($this->editor);
        $categories = [];
        foreach (range(1, 50) as $i) {
            $categories[] = ['slug' => 'topic-'.$i, 'label' => str_repeat('X', 80)];
        }
        $this->put('/admin/settings', array_replace(SiteSettings::read(), ['categories' => $categories]))->assertSessionHasNoErrors();
        $page = Post::factory()->create(['page_path' => '/gear']);
        $defaults = SiteMenu::findOrFail(1)->lists();
        $this->assertCount(51, $defaults['header']);
        $this->save($defaults['header'], [$this->link((string) $page->id)])->assertSessionHasNoErrors();
        $this->get('/admin/health')->assertOk()->assertDontSee('Unlinked page');
        $this->save([], [$this->link((string) $page->id, hidden: true)], 1)->assertSessionHasNoErrors();
        $this->get('/admin/health')->assertSee('Unlinked page')->assertSee('/admin/menus?page='.$page->id);
    }
}
