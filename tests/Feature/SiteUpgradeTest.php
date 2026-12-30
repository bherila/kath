<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Exercise the upgrade against populated tables in a separate, disposable in-memory database. */
final class SiteUpgradeTest extends TestCase
{
    private const string FILE = 'ffffffffffffffffffff';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        config(['database.connections.upgrade' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('upgrade');
        Schema::clearResolvedInstance('db.schema');
        $this->assertDatabaseIsSafeSqlite();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) >= '2027_01_10') {
                break;
            }
            if (basename($path) >= '2026_12_28') {
                (require $path)->up();
            }
        }
        DB::table('uploads')->insert(['key' => self::FILE, 'kind' => 'file', 'name' => 'sample.pdf', 'size' => 3]);
        Storage::disk('uploads')->put('files/'.self::FILE, 'abc');
    }

    public function test_first_site_keeps_existing_content_addresses_versions_links_and_files(): void
    {
        $post = ['summary' => 'Story', 'categories' => '[]', 'peaks' => '[]', 'published_at' => now()];
        DB::table('posts')->insert([
            $post + ['slug' => 'lake', 'title' => 'Lake', 'page_path' => '/lake'],
            $post + ['slug' => 'hill', 'title' => 'Hill', 'page_path' => '/hill'],
        ]);
        DB::table('page_addresses')->insert(['path' => '/lake', 'post_id' => 1, 'was_public' => true]);
        DB::table('published_page_links')->insert(['source_id' => 1, 'target_id' => 2]);
        DB::table('post_versions')->insert(['post_id' => 2, 'published' => true, 'blocks' => '[]', 'html' => '<p>Story</p>', 'created_at' => now()]);
        $image = str_repeat('a', 20);
        DB::table('uploads')->insert(['key' => $image, 'kind' => 'photo', 'name' => 'sample.jpg', 'size' => 5, 'widths' => '[480]']);
        Storage::disk('uploads')->put("photos/$image/480.webp", 'image');
        $variant = str_repeat('v', 20);
        DB::table('uploads')->insert(['key' => str_repeat('b', 20), 'kind' => 'track', 'name' => 'sample.gpx', 'size' => 2,
            'track' => json_encode(['hidden' => null, 'whole' => ['key' => $variant]])]);
        Storage::disk('uploads')->put("tracks/$variant.json", '[]');
        DB::table('site_settings')->update(['preview_key' => $image]);
        (require database_path('migrations/2027_01_10_000000_create_sites.php'))->up();
        $this->assertSame(2, DB::table('posts')->where('site_id', 1)->count());
        $this->assertDatabaseHas('page_addresses', ['site_id' => 1, 'path' => '/lake', 'post_id' => 1]);
        $this->assertDatabaseHas('published_page_links', ['site_id' => 1, 'source_id' => 1, 'target_id' => 2]);
        $this->assertDatabaseHas('post_versions', ['site_id' => 1, 'post_id' => 2, 'html' => '<p>Story</p>']);
        $this->assertDatabaseHas('site_settings', ['site_id' => 1, 'preview_key' => $image]);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        foreach (['files/'.self::FILE, "photos/$image/480.webp", "tracks/$variant.json"] as $key) {
            $this->assertSame(Storage::disk('uploads')->get($key), Storage::disk('uploads')->get('sites/1/'.$key));
        }
    }

    public function test_invalid_production_origins_stop_before_moving_files_or_changing_schema(): void
    {
        foreach (['http://localhost', 'https://localhost', 'https://www.example.test/path', 'http://www.example.test'] as $url) {
            config(['app.env' => 'production', 'app.url' => $url]);
            try {
                (require database_path('migrations/2027_01_10_000000_create_sites.php'))->up();
                $this->fail('Invalid production origin accepted');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('APP_URL', $e->getMessage());
            }
            $this->assertFalse(Schema::hasTable('sites'));
            Storage::disk('uploads')->assertMissing('sites/1/files/'.self::FILE);
        }
    }

    public function test_delivery_upgrade_includes_the_site_preview_even_without_any_posts(): void
    {
        config(['filesystems.media_delivery' => 'direct']);
        Storage::fake('delivery');
        $key = str_repeat('a', 20);
        DB::table('uploads')->insert(['key' => $key, 'kind' => 'photo', 'name' => 'preview.jpg', 'size' => 3, 'widths' => '[480]']);
        Storage::disk('uploads')->put("photos/$key/480.webp", 'abc');
        DB::table('site_settings')->update(['preview_key' => $key]);
        foreach (glob(database_path('migrations/2027_01_1[0-3]*.php')) as $path) {
            (require $path)->up();
        }
        Storage::disk('delivery')->assertExists("sites/1/media/$key/480.webp");
        Storage::disk('delivery')->assertMissing('sites/1/files/'.self::FILE);
    }

    public function test_only_public_links_are_indexed_when_upgrading_existing_posts(): void
    {
        $old = ['summary' => 'Story', 'categories' => '[]', 'peaks' => '[]', 'html' => '<a href="/files/'.self::FILE.'">Download</a>'];
        DB::table('posts')->insert($old + ['slug' => 'lake', 'title' => 'Lake', 'published_at' => now()]);
        DB::table('posts')->insert($old + ['slug' => 'hill', 'title' => 'Hill']);
        foreach (glob(database_path('migrations/2027_01_1[0-3]*.php')) as $path) {
            (require $path)->up();
        }
        $this->assertDatabaseHas('published_media', ['site_id' => 1, 'asset' => self::FILE, 'owner' => 'post-1']);
        $this->assertDatabaseCount('published_media', 1);
    }

    public function test_mismatched_storage_copy_cannot_be_overwritten_or_activate_partial_schema(): void
    {
        $destination = 'sites/1/files/'.self::FILE;
        Storage::disk('uploads')->put($destination, 'bad');
        try {
            (require database_path('migrations/2027_01_10_000000_create_sites.php'))->up();
            $this->fail('Expected a verification failure.');
        } catch (RuntimeException $failure) {
            $this->assertStringContainsString('copy', $failure->getMessage());
        }
        $this->assertFalse(Schema::hasTable('sites'));
        $this->assertSame('bad', Storage::disk('uploads')->get($destination));
        $this->assertSame('abc', Storage::disk('uploads')->get('files/'.self::FILE));
    }
}
