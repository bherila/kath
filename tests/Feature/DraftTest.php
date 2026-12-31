<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DraftTest extends TestCase
{
    use RefreshDatabase;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'editor-1']));
        $this->post = Post::factory()->draft()->create();
    }

    public function test_the_editor_knows_whether_the_page_is_live(): void
    {
        $live = Post::factory()->create(['page_path' => '/gear']);
        $this->get(route('admin.posts.editor', $this->post))->assertOk()->assertSee('"liveUrl":null', false)->assertSee('"indexUrl":"\/admin\/posts"', false);
        $this->get(route('admin.posts.editor', $live))->assertOk()->assertSee('"liveUrl":"\/gear"', false)->assertSee('"indexUrl":"\/admin\/pages"', false);
    }

    public function test_the_editor_opens_with_the_saved_blocks(): void
    {
        $this->save([self::text('Quote " and </script>')], '<p>x</p>')->assertOk();

        $page = (string) $this->get("/admin/posts/{$this->post->slug}/editor")->assertOk()->getContent();

        preg_match('/id="editor-settings"[^>]*>(.*?)<\/script>/s', $page, $match);
        $settings = json_decode($match[1], true);
        $this->assertSame([self::text('Quote " and </script>')], $settings['blocks']);
        $this->assertSame(1, $settings['revision']);
    }

    public function test_only_editors_can_open_or_save_a_draft(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get("/admin/posts/{$this->post->slug}/editor")->assertForbidden();
        $this->save([], '')->assertForbidden();
    }

    public function test_text_is_saved_exactly_as_typed(): void
    {
        $this->save([self::text("    code first \n"), self::text('')], '<p>x</p>')->assertOk();

        $this->assertSame([self::text("    code first \n"), self::text('')], $this->post->refresh()->draft);
    }

    public function test_readers_see_nothing_new_until_it_is_published(): void
    {
        $this->save([self::text('One')], '<p>First edition</p>');
        $this->publish();
        $this->save([self::text('Two')], '<p>Second edition</p>', 1);

        $this->get($this->url())->assertSee('First edition')->assertDontSee('Second edition');
        $this->get($this->url().'?draft')->assertSee('Second edition')->assertSee('noindex');
        $this->get("/admin/posts/{$this->post->slug}/edit")->assertSee('Review changes');
        $this->asReader(fn () => $this->get($this->url().'?draft')->assertSee('First edition')->assertDontSee('Second edition'));

        $this->publish();
        $this->get($this->url())->assertSee('Second edition');
    }

    public function test_saving_a_draft_does_not_change_the_public_update_date(): void
    {
        $before = $this->post->updated_at;
        $this->travel(1)->days();

        $this->save([self::text('Later')], '<p>Later</p>');

        $this->assertEquals($before, $this->post->refresh()->updated_at);
    }

    public function test_an_out_of_date_tab_cannot_overwrite_newer_work(): void
    {
        $this->save([self::text('Newer')], '<p>Newer</p>')->assertJson(['revision' => 1]);

        $this->save([self::text('Older')], '<p>Older</p>')->assertConflict();

        $this->assertSame([self::text('Newer')], $this->post->refresh()->draft);
    }

    public function test_repeating_a_save_whose_reply_was_lost_is_not_a_conflict(): void
    {
        $this->save([self::text('Same')], '<p>Same</p>');

        $this->save([self::text('Same')], '<p>Same</p>')->assertOk()->assertJson(['revision' => 1]);
    }

    public function test_an_earlier_version_can_be_brought_back_without_losing_the_draft(): void
    {
        $this->save([self::text('One')], '<p>First edition</p>');
        $this->publish();
        $this->save([self::text('Two')], '<p>Unpublished work</p>', 1);
        $first = $this->post->versions()->sole();

        $this->get("/admin/posts/{$this->post->slug}/versions/{$first->id}")->assertSee('First edition');
        $this->post("/admin/posts/{$this->post->slug}/versions/{$first->id}/restore", ['revision' => $this->post->refresh()->draft_revision])->assertRedirect();

        $this->post->refresh();
        $this->assertSame([self::text('One')], $this->post->draft);
        $this->assertSame([false, true], $this->post->versions()->pluck('published')->all());
        $this->assertStringContainsString('Unpublished work', $this->post->versions()->first()->html);
        $this->save([self::text('Stale tab')], '<p>x</p>', 2)->assertConflict();

        // Going back and forth adds no copies of what is already kept.
        $this->post("/admin/posts/{$this->post->slug}/versions/{$first->id}/restore", ['revision' => $this->post->refresh()->draft_revision]);
        $this->assertSame(2, $this->post->versions()->count());
    }

    public function test_a_version_belongs_to_its_own_post(): void
    {
        $this->save([self::text('One')], '<p>x</p>');
        $this->publish();
        $other = Post::factory()->create();
        $id = $this->post->versions()->sole()->id;

        $this->get("/admin/posts/{$other->slug}/versions/{$id}")->assertNotFound();
        $this->post("/admin/posts/{$other->slug}/versions/{$id}/restore")->assertNotFound();
    }

    public function test_html_that_blocks_never_produce_is_removed(): void
    {
        $this->save([self::text('x')], '<div class="block-text" onclick="a()"><script>bad()</script><p>Fine</p>'
            .'<a href="javascript:bad()">one</a><a href="https://example.test">two</a><iframe src="/x"></iframe><img src="/x"></div>');

        $this->assertSame(
            '<div class="block-text"><p>Fine</p><a>one</a><a href="https://example.test">two</a><img /></div>',
            $this->post->refresh()->draft_html,
        );
    }

    public function test_a_long_post_is_not_cut_short(): void
    {
        $this->save([self::text('x')], '<p>'.str_repeat('word ', 20_000).'end</p>')->assertOk();

        $this->assertStringEndsWith('end</p>', $this->post->refresh()->draft_html);
    }

    public function test_nested_blocks_are_accepted_and_unknown_fields_dropped(): void
    {
        $columns = ['type' => 'Columns', 'props' => ['id' => 'c', 'layout' => 'three', 'first' => [self::text('In a column')], 'second' => [], 'third' => []]];
        $section = ['type' => 'Section', 'props' => ['id' => 's', 'background' => 'plain', 'width' => 'wide', 'content' => [$columns]]];
        $sent = $section;
        $sent['props']['extra'] = 'dropped';

        $this->save([$sent], '<p>x</p>')->assertOk();

        $this->assertSame([$section], $this->post->refresh()->draft);
    }

    /** @return array<string, array{mixed}> */
    public static function badBlocks(): array
    {
        $columns = fn (array $first): array => ['type' => 'Columns', 'props' => ['id' => 'c', 'first' => $first]];

        return [
            'unknown type' => [['type' => 'Script', 'props' => ['id' => 'a']]],
            'not a block' => ['text'],
            'no ID' => [['type' => 'Markdown', 'props' => ['text' => 'x']]],
            'columns inside columns' => [$columns([$columns([])])],
            'section inside columns' => [$columns([['type' => 'Section', 'props' => ['id' => 's']]])],
            'choice not on the list' => [['type' => 'Columns', 'props' => ['id' => 'c', 'layout' => 'ten']]],
            'text in a number' => [['type' => 'TripFacts', 'props' => ['id' => 't', 'distance' => 'far']]],
            'number out of range' => [['type' => 'TripFacts', 'props' => ['id' => 't', 'gain' => -5]]],
            'text too long' => [['type' => 'Markdown', 'props' => ['id' => 'a', 'text' => str_repeat('x', 50_001)]]],
            'list instead of text' => [['type' => 'Markdown', 'props' => ['id' => 'a', 'text' => ['x']]]],
        ];
    }

    #[DataProvider('badBlocks')]
    public function test_bad_blocks_are_refused(mixed $block): void
    {
        $this->save([$block], '<p>x</p>')->assertUnprocessable();

        $this->assertNull($this->post->refresh()->draft);
    }

    /** @return array{type: string, props: array{id: string, text: string}} */
    private static function text(string $text): array
    {
        return ['type' => 'Markdown', 'props' => ['id' => 'Markdown-1', 'text' => $text]];
    }

    /** @param list<mixed> $blocks */
    private function save(array $blocks, string $html, int $revision = 0): TestResponse
    {
        return $this->putJson("/admin/posts/{$this->post->slug}/draft", ['blocks' => $blocks, 'html' => $html, 'revision' => $revision]);
    }

    private function publish(): void
    {
        $this->post("/admin/posts/{$this->post->slug}/publish", ['revision' => $this->post->refresh()->draft_revision])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function url(): string
    {
        return "/blog/{$this->post->slug}";
    }

    private function asReader(callable $check): void
    {
        $editor = auth()->user();
        auth()->forgetGuards();
        $check();
        $this->actingAs($editor);
    }
}
