<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefreshTest extends TestCase
{
    use RefreshDatabase;

    private Post $post;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'editor-1']));
        $this->post = Post::factory()->draft()->create();
        $this->url = "/admin/posts/{$this->post->slug}";

        foreach (['One', 'Two', 'Three'] as $revision => $text) {
            $this->putJson("{$this->url}/draft", ['blocks' => [['type' => 'Markdown', 'props' => ['id' => 'a', 'text' => $text]]], 'html' => "<p>{$text}</p>", 'revision' => $revision])->assertOk();
            if ($text !== 'Three') {
                $this->post("{$this->url}/publish", ['revision' => $this->post->refresh()->draft_revision])->assertSessionHasNoErrors();
            }
        }
        $this->post->refresh();
    }

    public function test_readers_get_the_new_html_of_the_live_version_only(): void
    {
        $before = $this->post->updated_at;
        $this->travel(1)->days();
        [$live, $old] = $this->getJson("{$this->url}/html")->assertOk()->assertJson(['revision' => 3])->json('versions');
        $this->assertSame('Two', $live['blocks'][0]['props']['text']);

        $this->putJson("{$this->url}/html/{$old['id']}", ['html' => '<p>New one</p>'])->assertOk();
        $this->assertSame('<p>Two</p>', $this->post->refresh()->html);

        $this->putJson("{$this->url}/html/{$live['id']}", ['html' => '<p>New two</p><script>x</script>'])->assertOk();
        $this->assertSame('<p>New two</p>', $this->post->refresh()->html);

        $this->assertSame(['<p>New two</p>', '<p>New one</p>'], $this->post->versions()->pluck('html')->all());
        $this->assertSame('<p>Three</p>', $this->post->draft_html);
        $this->assertTrue($this->post->hasUnpublishedChanges());
        $this->assertEquals($before, $this->post->updated_at);
    }

    public function test_a_draft_is_refreshed_unless_it_has_changed_since(): void
    {
        $this->putJson("{$this->url}/html", ['html' => '<p>Late</p>', 'revision' => 2])->assertConflict();
        $this->putJson("{$this->url}/html", ['html' => '<p>New three</p>', 'revision' => 3])->assertOk();

        $this->assertSame(['<p>New three</p>', 3], [$this->post->refresh()->draft_html, $this->post->draft_revision]);
    }

    public function test_a_post_emptied_since_stays_empty(): void
    {
        $this->putJson("{$this->url}/draft", ['blocks' => [], 'html' => '', 'revision' => 3])->assertOk();
        $this->post("{$this->url}/publish", ['revision' => $this->post->refresh()->draft_revision])->assertSessionHasNoErrors();
        $version = $this->post->versions()->first();

        $this->putJson("{$this->url}/html/{$version->id}", ['html' => '<p>Back again</p>'])->assertOk();

        $this->assertSame('', $this->post->refresh()->html);
    }

    public function test_the_page_lists_every_post_for_editors_only(): void
    {
        $this->get('/admin/refresh')->assertOk()->assertSee($this->post->slug);

        $this->actingAs(User::factory()->create());
        $this->get('/admin/refresh')->assertForbidden();
        $this->putJson("{$this->url}/html", ['html' => '', 'revision' => 3])->assertForbidden();
    }
}
