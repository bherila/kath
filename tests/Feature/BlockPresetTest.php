<?php

namespace Tests\Feature;

use App\Models\BlockPreset;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BlockPresetTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/block-presets/Gallery';

    private const GALLERY = ['name' => 'Wide', 'settings' => ['layout' => 'three', 'fit' => 'contain', 'ratio' => 'wide']];

    private const TRACK = ['name' => 'Wide', 'settings' => [
        'layout' => 'wide-left', 'height' => 'large', 'profile' => 'shown',
        'distanceUnit' => 'km', 'elevationUnit' => 'm', 'showDistance' => 'shown',
        'showGain' => 'hidden', 'showHigh' => 'shown',
    ]];

    protected function setUp(): void
    {
        parent::setUp();
        config(['site.editors' => ['first', 'second'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs(User::factory()->create(['oauth_subject' => 'first']));
    }

    public function test_presets_are_shared_by_editors_only_on_the_same_site_and_block_type(): void
    {
        Site::provision('lake.example.test', ['second']);
        $id = $this->postJson(self::URL, self::GALLERY)->assertCreated()->json('id');
        $this->postJson(self::URL, self::GALLERY)->assertUnprocessable();
        $this->postJson('/admin/block-presets/Track', self::TRACK)->assertCreated();
        $this->actingAs(User::factory()->create(['oauth_subject' => 'second']));
        $this->getJson(self::URL)->assertExactJson([['id' => $id] + self::GALLERY]);
        $this->deleteJson('/admin/block-presets/Track/'.$id)->assertNotFound();
        $other = 'https://lake.example.test'.self::URL;
        $this->getJson($other)->assertExactJson([]);
        $this->deleteJson($other.'/'.$id)->assertNotFound();
        $this->postJson($other, self::GALLERY)->assertCreated();
        $this->deleteJson('http://localhost'.self::URL.'/'.$id)->assertNoContent();
        $this->getJson('http://localhost'.self::URL)->assertExactJson([]);
        $this->getJson($other)->assertJsonCount(1);
    }

    public function test_only_named_display_choices_are_accepted(): void
    {
        $url = '/admin/block-presets/Track';
        foreach (['ends' => 'shown', 'download' => 'yes', 'track' => ['key' => 'private'], 'height' => 'bad'] as $key => $value) {
            $payload = self::TRACK;
            $payload['settings'][$key] = $value;
            $this->postJson($url, $payload)->assertUnprocessable();
        }
        $this->postJson(self::URL, ['name' => str_repeat('a', 61)] + self::GALLERY)->assertUnprocessable();
        $this->postJson(self::URL, ['settings' => ['photos' => []] + self::GALLERY['settings']] + self::GALLERY)->assertUnprocessable();
        $this->postJson(self::URL, ['settings' => ['fit' => 'cover']] + self::GALLERY)->assertUnprocessable();
        $this->getJson('/admin/block-presets/Photo')->assertNotFound();
        $this->assertDatabaseCount('block_presets', 0);
    }

    public function test_the_limit_is_per_site_and_block_type(): void
    {
        for ($i = 1; $i <= 40; $i++) {
            BlockPreset::create(['type' => 'Gallery', 'name' => 'Gallery '.$i] + self::GALLERY);
        }
        $this->postJson(self::URL, self::GALLERY)->assertUnprocessable();
        $this->postJson('/admin/block-presets/Track', self::TRACK)->assertCreated();
        Site::provision('ridge.example.test', ['first']);
        $this->postJson('https://ridge.example.test'.self::URL, self::GALLERY)->assertCreated();
    }

    public function test_non_editors_cannot_read_create_or_delete_presets(): void
    {
        $id = $this->postJson(self::URL, self::GALLERY)->assertCreated()->json('id');
        $this->actingAs(User::factory()->create(['oauth_subject' => 'reader']));
        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, self::GALLERY)->assertForbidden();
        $this->deleteJson(self::URL.'/'.$id)->assertForbidden();
        $this->assertDatabaseCount('block_presets', 1);
    }
}
