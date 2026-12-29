<?php

namespace Tests\Feature;

use App\Blocks\BlockHtml;
use App\Blocks\PageLinks;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PageLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_links_follow_the_target_in_live_drafts_and_versions(): void
    {
        $this->withoutVite();
        $target = Post::factory()->create(['title' => 'North ridge']);
        $source = Post::factory()->draft()->create(['title' => 'Walk']);
        $editor = User::factory()->create(['oauth_subject' => 'editor-1']);
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($editor);
        $this->get('/admin/posts/walk/editor')->assertOk()->assertSee('North ridge');
        $blocks = [['type' => 'Markdown', 'props' => ['id' => 'a', 'text' => "[Trail](page:{$target->id})"]]];
        $html = '<a data-page="'.$target->id.'">Trail</a>';
        $this->putJson('/admin/posts/walk/draft', ['blocks' => $blocks, 'revision' => 0, 'html' => $html])->assertOk();
        $source->publish($editor);
        $version = $source->versions()->sole();
        $this->get('/blog/walk')->assertSee('href="/blog/north-ridge"', false);
        $target->forceFill(['slug' => 'south-ridge'])->save();
        foreach (['/blog/walk', '/blog/walk?draft=1', '/admin/posts/walk/versions/'.$version->id] as $path) {
            $this->get($path)->assertOk()->assertSee('href="/blog/south-ridge"', false)->assertDontSee('data-page=', false);
        }
        $this->assertSame($blocks, $version->blocks);
        $this->assertSame($html, $source->refresh()->html);
    }

    public function test_links_are_resolved_in_bulk_and_cannot_expose_drafts_or_follow_reused_paths(): void
    {
        $published = Post::factory()->create(['title' => 'First']);
        $draft = Post::factory()->draft()->create(['title' => 'Hidden']);
        $gone = Post::factory()->create(['title' => 'Removed']);
        $gone->delete();
        Post::factory()->create(['title' => 'Removed']);
        $html = BlockHtml::clean(str_repeat('<a data-page="'.$published->id.'">Go</a>', 20)
            .'<a data-page="'.$draft->id.'" href="/wrong"><strong>Private</strong></a>'
            .'<a data-page="'.$gone->id.'">Old</a><a data-page="admin">Bad</a>'
            .'<a data-page="home">Home</a><a href="https://example.test">External</a>');
        DB::enableQueryLog();
        $result = PageLinks::resolve($html);
        $this->assertCount(1, DB::getQueryLog());
        $this->assertSame(20, substr_count($result, 'href="/blog/first"'));
        $this->assertStringContainsString('<strong>Private</strong>', $result);
        $this->assertStringContainsString('Old', $result);
        $this->assertSame(22, substr_count($result, 'href='));
        $this->assertStringContainsString('href="/"', $result);
        $this->assertStringContainsString('href="https://example.test"', $result);
        $this->assertStringNotContainsString('data-page', $result);
    }
}
