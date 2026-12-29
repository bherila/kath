<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EditPostsTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = [
        'title' => 'A long walk',
        'summary' => 'Up and down again.',
        'happened_on' => '2026-07-04',
        'categories' => ['14ers', 'backpacking'],
        'peaks_text' => "Example Peak, 14,000 ft\nSecond Peak 13900\n",
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'editor-1']));
    }

    public function test_a_new_post_starts_as_a_draft(): void
    {
        $this->post('/admin/posts', self::FORM)->assertRedirect('/admin/posts/a-long-walk/editor');

        $post = Post::query()->sole();
        $this->assertFalse($post->isPublished());
        $this->assertSame(['14ers', 'backpacking'], $post->categories);
        $this->assertEquals([
            ['name' => 'Example Peak', 'elevation' => 14000],
            ['name' => 'Second Peak', 'elevation' => 13900],
        ], $post->peaks);
        $this->get('/admin/posts/a-long-walk/edit')->assertOk()->assertSee('Example Peak, 14,000');
    }

    public function test_publishing_and_unpublishing(): void
    {
        $post = Post::factory()->draft()->create();

        $this->post("/admin/posts/{$post->slug}/publish", ['revision' => 0])->assertSessionHasNoErrors();
        $this->get('/blog')->assertSee($post->title);

        $this->post("/admin/posts/{$post->slug}/unpublish");
        $this->get('/blog')->assertDontSee($post->title);
    }

    public function test_changing_the_title_keeps_the_address(): void
    {
        $post = Post::factory()->create(['title' => 'First name']);

        $this->put("/admin/posts/{$post->slug}", ['title' => 'Second name', 'revision' => 0] + self::FORM)->assertSessionHasNoErrors();
        $this->get('/blog/first-name')->assertSee('First name')->assertDontSee('Second name');
        $this->post("/admin/posts/{$post->slug}/publish", ['revision' => 1])->assertSessionHasNoErrors();

        $this->get('/blog/first-name')->assertOk()->assertSee('Second name');
    }

    public function test_posts_with_the_same_title_get_different_addresses(): void
    {
        $this->post('/admin/posts', self::FORM);
        $this->post('/admin/posts', self::FORM);

        $this->assertSame(['a-long-walk', 'a-long-walk-2'], Post::query()->orderBy('id')->pluck('slug')->all());
    }

    public function test_deleting_a_post(): void
    {
        $post = Post::factory()->create();

        $this->delete("/admin/posts/{$post->slug}")->assertRedirect('/admin/posts');

        $this->assertDatabaseCount('posts', 0);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function mistakes(): array
    {
        return [
            'no title' => [['title' => ''], 'title'],
            'no categories' => [['categories' => []], 'categories'],
            'unknown category' => [['categories' => ['sailing']], 'categories.0'],
            'not a date' => [['happened_on' => 'yesterday'], 'happened_on'],
            'peak without an elevation' => [['peaks_text' => 'Example Peak'], 'peaks.0.elevation'],
        ];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('mistakes')]
    public function test_mistakes_are_not_saved(array $change, string $field): void
    {
        $this->from('/admin/posts/create')->post('/admin/posts', [...self::FORM, ...$change])->assertSessionHasErrors($field);

        $this->assertDatabaseCount('posts', 0);
        $this->get('/admin/posts/create')->assertOk()->assertSee('Not saved.');
    }
}
