<?php

namespace Tests\Feature;

use App\Blocks\TripLists;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use App\Uploads\MediaUsage;
use App\View\TripCover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TripCoverTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Post $trip;

    private Upload $image;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->actingAs($this->editor);
        $this->trip = Post::factory()->create();
        $this->image = Upload::create(['key' => str_repeat('a', 20), 'name' => 'ridge.jpg', 'kind' => 'photo', 'width' => 2200, 'height' => 1100, 'widths' => [480, 960, 1600, 2200], 'size' => 1234]);
    }

    private function submit(?array $cover, int $revision = 0, array $extra = []): TestResponse
    {
        return $this->put(route('admin.posts.update', $this->trip), $extra + compact('cover', 'revision') + $this->trip->details());
    }

    private function choice(): array
    {
        return ['key' => $this->image->key, 'alt' => 'Winter ridge', 'focus' => 'end'];
    }

    public function test_cover_is_private_until_published_and_protected_in_every_state(): void
    {
        $key = $this->image->key;
        $this->get(route('admin.posts.edit', $this->trip))->assertOk()->assertSee('Cover image')->assertSee('Choose from library');
        $this->get('/admin/posts/create')->assertDontSee('Cover image');
        $this->submit($this->choice())->assertSessionHasNoErrors();
        $this->assertSame($this->image->forBlock() + ['alt' => 'Winter ridge', 'focus' => 'end'], $this->trip->refresh()->draftCopy()->cover);
        $this->get(route('admin.posts.review', $this->trip))->assertOk()->assertSee("/media/$key/");
        $this->get('/blog')->assertDontSee($key);
        $this->get($this->trip->publicPath())->assertDontSee($key);
        $this->delete('/admin/media/'.$this->image->id, ['confirm' => 1])->assertSessionHasErrors('media');
        $this->trip->publish($this->editor, 1);
        foreach (['/', '/blog', '/backpacking'] as $url) {
            $this->get($url)->assertOk()->assertSee("/media/$key/960.webp")->assertSee('Winter ridge')->assertSee('cover-end');
        }
        $this->get($this->trip->publicPath())->assertSee("/media/$key/1600.webp")->assertSee('og:image:alt')->assertSee('content="800"', false)->assertDontSee('<img ', false);
        $this->submit(null, 1)->assertSessionHasNoErrors();
        $this->get('/blog')->assertSee($key);
        $this->delete('/admin/media/'.$this->image->id, ['confirm' => 1])->assertSessionHasErrors('media');
        $this->trip->publish($this->editor, 2);
        $this->get('/blog')->assertDontSee($key);
        $this->delete('/admin/media/'.$this->image->id, ['confirm' => 1])->assertSessionHasErrors('history');
        $this->assertTrue(collect(MediaUsage::scan($this->image)->forUpload($this->image))->every(fn ($use) => $use['history']));
    }

    public function test_legacy_restore_keeps_current_cover_and_stale_restore_cannot_revive_deleted_media(): void
    {
        $old = $this->trip->details();
        unset($old['cover']);
        $snapshot = $this->trip->versions()->create(['published' => false, 'blocks' => [], 'html' => '', 'details' => $old]);
        $this->submit($this->choice())->assertSessionHasNoErrors();
        $this->trip->restore($snapshot, $this->editor, 1);
        $this->assertSame($this->image->key, $this->trip->draftCopy()->cover['key']);
        $saved = $this->trip->versions()->where('id', '!=', $snapshot->id)->firstOrFail();
        $this->trip->discard($this->editor, 2);
        $this->assertNull($this->trip->refresh()->draftCopy()->cover);
        $this->image->delete();
        $this->expectException(ValidationException::class);
        $this->trip->restore($saved, $this->editor, 3);
    }

    public function test_only_available_photos_and_valid_crop_choices_can_be_saved(): void
    {
        $this->submit(['focus' => 'bad'] + $this->choice())->assertSessionHasErrors('cover.focus');
        $this->submit(['width' => 700] + $this->choice())->assertSessionHasErrors('cover');
        foreach (['file', 'track'] as $kind) {
            $this->image->update(['kind' => $kind]);
            $this->submit($this->choice())->assertSessionHasErrors('cover.key');
        }
        $this->image->update(['kind' => 'photo']);
        $this->image->delete();
        $this->submit($this->choice())->assertSessionHasErrors('cover.key');
    }

    public function test_conflict_keeps_the_selected_cover_and_missing_alt_is_actionable(): void
    {
        $this->submit($this->choice())->assertSessionHasNoErrors();
        $other = ['alt' => '', 'focus' => 'start'] + $this->choice();
        $this->submit($other)->assertStatus(409)->assertSee('Winter ridge')->assertSee('cover-start')->assertSee('cover-end');
        $this->submit($other, 1, ['keep_saved' => ['cover' => 'cover']])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->trip->refresh()->draft_revision);
        $this->submit($other, 1)->assertSessionHasNoErrors();
        $this->get('/admin/health')->assertSee('Missing alt text')->assertSee(route('admin.posts.edit', $this->trip));
    }

    public function test_unchanged_html_form_order_keeps_revision_and_validation_retains_new_selection(): void
    {
        $this->submit($this->choice())->assertSessionHasNoErrors();
        $this->submit($this->choice(), 1)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->trip->refresh()->draft_revision);
        $edit = route('admin.posts.edit', $this->trip);
        $this->from($edit)->submit(['alt' => 'Unsaved new description'] + $this->choice(), 1, ['summary' => ''])->assertSessionHasErrors('summary');
        $this->get($edit)->assertOk()->assertSee('Unsaved new description');
        $this->submit(['key' => '', 'alt' => '', 'focus' => 'center'], 1)->assertSessionHasNoErrors();
        $this->assertNull($this->trip->refresh()->draftCopy()->cover);
    }

    public function test_nested_trip_images_keep_reading_order_and_first_description(): void
    {
        $first = ['photo' => $this->image->forBlock(), 'alt' => 'Ridge'];
        $lake = $this->image->replicate()->fill(['key' => str_repeat('b', 20)]);
        $lake->save();
        $next = ['photo' => $lake->forBlock(), 'alt' => 'Lake'];
        $gallery = ['type' => 'Gallery', 'props' => ['photos' => [['alt' => 'Repeat'] + $first, $next]]];
        $blocks = [['type' => 'Section', 'props' => ['content' => [
            ['type' => 'Photo', 'props' => $first], ['type' => 'Columns', 'props' => ['first' => [$gallery]]],
        ]]]];
        $this->assertSame(['Ridge', 'Lake'], array_column(TripCover::choices($blocks), 'alt'));
        $this->trip->saveDraft($blocks, '', 0);
        $this->get(route('admin.posts.edit', $this->trip))->assertOk()->assertSeeInOrder(['In this trip', 'Ridge', 'Lake']);
    }

    public function test_replace_live_image_restore_and_fallback_metadata(): void
    {
        $default = str_repeat('d', 20);
        $this->image->replicate()->fill(['key' => $default])->save();
        DB::table('site_settings')->where('id', 1)->update(['preview_key' => $default, 'settings' => json_encode(['preview_width' => 480])]);
        $this->get($this->trip->publicPath())->assertOk()->assertSee("/media/$default/480.webp");
        $this->submit($this->choice())->assertSessionHasNoErrors();
        $this->trip->publish($this->editor);
        $old = $this->trip->liveVersion();
        $new = $this->image->replicate();
        $new->key = str_repeat('b', 20);
        $new->save();
        $this->submit(['key' => $new->key] + $this->choice(), 1)->assertSessionHasNoErrors();
        $this->get($this->trip->publicPath())->assertSee($this->image->key)->assertDontSee($new->key)->assertDontSee($default);
        $this->get(route('admin.posts.review', $this->trip))->assertSee($this->image->key)->assertSee($new->key);
        $this->trip->publish($this->editor);
        $this->get(route('admin.posts.versions.show', [$this->trip, $old]))->assertOk()->assertSee($this->image->key);
        $this->trip->restore($old, $this->editor, 2);
        $this->assertSame($this->image->key, $this->trip->refresh()->draftCopy()->cover['key']);
        $this->get('/blog')->assertSee($new->key)->assertDontSee($this->image->key);
    }

    public function test_list_blocks_use_live_metadata_without_per_card_upload_queries(): void
    {
        $this->submit($this->choice())->assertSessionHasNoErrors();
        $this->trip->publish($this->editor);
        $source = Post::factory()->create(['title' => 'Other']);
        $this->assertSame($this->trip->cover, TripLists::editor($source)['trips'][0]['cover']);
        foreach (TripLists::TYPES as $type) {
            $tree = [['type' => $type, 'props' => ['id' => 'list', 'limit' => '4', 'category' => 'backpacking', 'heading' => 'Trips', 'trips' => [(string) $this->trip->id]]]];
            $this->assertStringContainsString($this->image->key, TripLists::render($source, '<div data-trip-list="list"></div>', $tree));
        }
        DB::enableQueryLog();
        $this->get('/blog')->assertOk();
        $base = count(DB::getQueryLog());
        Post::factory()->count(8)->sequence(fn ($s) => ['title' => 'More '.$s->index, 'cover' => $this->trip->cover])->create();
        DB::flushQueryLog();
        $this->get('/blog')->assertOk()->assertSee('loading="lazy"', false);
        $this->assertLessThanOrEqual($base, count(DB::getQueryLog()));
    }
}
