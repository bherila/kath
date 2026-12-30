<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReleaseCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_smoke_check_renders_pages_and_leaves_address_history_alone(): void
    {
        $editor = User::factory()->create();
        $page = Post::factory()->create(['page_path' => '/first']);
        $page->saveDetails(['title' => 'Walk', 'summary' => 'Trail', 'page_path' => '/next'], 0);
        $page->publish($editor);
        Post::factory()->draft()->create(['page_path' => '/private']);
        Post::factory()->create(['page_path' => '/']);
        $history = DB::table('page_addresses')->orderBy('path')->get();

        $this->artisan('release:verify')->assertSuccessful();
        $this->artisan('release:verify')->assertSuccessful();
        $this->assertEquals($history, DB::table('page_addresses')->orderBy('path')->get());
        $this->get('/first')->assertStatus(301)->assertHeader('Location', '/next');
    }

    public function test_missing_or_incorrect_address_claims_prevent_reopening(): void
    {
        Post::factory()->create(['page_path' => '/guide']);
        DB::table('page_addresses')->where('path', '/guide')->update(['was_public' => false]);
        $this->artisan('release:verify')->assertFailed();
        DB::table('page_addresses')->where('path', '/guide')->delete();
        $this->artisan('release:verify')->assertFailed();
    }

    public function test_an_unapplied_migration_blocks_reopening_even_if_the_table_exists(): void
    {
        DB::table('migrations')->where('migration', '2027_01_03_000000_version_post_details')->delete();
        $this->artisan('release:verify')->assertFailed();
    }

    public function test_missing_editor_defaults_stop_a_release_before_rendering(): void
    {
        DB::table('site_menus')->delete();
        $this->artisan('release:verify')->assertFailed();
    }

    public function test_incomplete_collections_or_unusable_redirect_modes_prevent_reopening(): void
    {
        config(['filesystems.media_delivery' => 'redirect']);
        $this->artisan('release:verify')->assertFailed();
        config(['filesystems.media_public_origin' => 'https://'.parse_url(config('app.url'), PHP_URL_HOST)]);
        $this->artisan('release:verify')->assertFailed();
        config(['filesystems.media_public_origin' => 'https://assets.example.test']);
        $this->artisan('release:verify')->assertSuccessful();
        DB::table('cms_collections')->where('system_key', 'peaks')->update(['live' => null]);
        $this->artisan('release:verify')->assertFailed();
    }
}
