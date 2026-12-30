<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Site;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class SiteOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_operator_provisions_verified_domains_rotates_host_and_updates_editors(): void
    {
        $options = ['host' => 'old.example.test', '--editor' => ['one'], '--alias' => ['www.example.test']];
        $this->artisan('sites:configure', $options)->assertSuccessful();
        $this->assertNull(Site::resolve('old.example.test'));
        $this->artisan('sites:configure', $options + ['--apply' => true])->assertFailed();
        $this->artisan('sites:configure', $options + ['--apply' => true, '--verified' => true])->assertSuccessful();
        $site = Site::resolve('old.example.test');
        $this->assertTrue($site->allows('one'));
        $site->run(fn () => Post::factory()->create(['page_path' => '/guide', 'title' => 'Lake report']));
        $rotate = ['host' => 'new.example.test', '--site' => $site->id, '--verified' => true, '--apply' => true, '--editor' => ['two']];
        $this->artisan('sites:configure', $rotate)->assertSuccessful();
        $this->artisan('sites:configure', $rotate)->assertSuccessful();
        $this->get('https://old.example.test/guide')->assertStatus(301)->assertHeader('Location', 'https://new.example.test/guide');
        $this->get('https://www.example.test/guide')->assertStatus(301)->assertHeader('Location', 'https://new.example.test/guide');
        $this->get('https://new.example.test/guide')->assertOk()->assertSee('Lake report');
        $this->assertFalse(Site::current()->allows('one'));
        $this->assertTrue(Site::current()->allows('two'));
        $this->artisan('sites:configure', ['host' => 'new.example.test', '--site' => $site->id, '--apply' => true, '--disable' => true])->assertSuccessful();
        $this->get('https://new.example.test/guide')->assertNotFound();
    }

    public function test_no_implicit_takeover_or_hostname_fallback(): void
    {
        Site::provision('lake.example.test', [], ['alias.example.test']);
        foreach (['ALIAS.example.test.', '*.example.test', 'lake.example.test/admin', 'lake.example.test:44', 'river.example.test..'] as $host) {
            $this->artisan('sites:configure', ['host' => $host, '--site' => 1, '--apply' => true, '--verified' => true])->assertFailed();
        }
        $this->assertSame('localhost', Site::find(1)->primary_host);
        $this->assertSame('xn--bcher-kva.example.test', Site::normalize('Bücher.example.test.'));
        request()->attributes->remove(Site::class);
        $this->expectException(\LogicException::class);
        Post::count();
    }

    public function test_inactive_site_cannot_restore_serialized_models_on_another_worker(): void
    {
        $lake = Site::provision('lake.example.test', []);
        $post = $lake->run(fn () => Post::factory()->create());
        $this->assertNull((new Post)->newQueryForRestoration($post->id)->first());
        $lake->update(['enabled' => false]);
        $this->expectException(ModelNotFoundException::class);
        $lake->run(fn () => Post::count());
    }

    public function test_parallel_jobs_and_local_sign_in_callbacks_have_site_context(): void
    {
        $site = Site::provision('lake.example.test', ['second']);
        $this->artisan('health:check-links')->assertSuccessful();
        foreach ([1, $site->id] as $id) {
            $this->assertTrue(Cache::has('site.'.$id.'.health.last-check'));
        }
        config(['bherila-auth.oauth_client.client_id' => 'test', 'bherila-auth.oauth_client.client_secret' => 'test',
            'bherila-auth.oauth_client.base_url' => 'https://id.example.test', 'session.domain' => '.example.test']);
        $prior = config('bherila-auth.oauth_client.redirect_uri');
        $response = $this->get('https://lake.example.test/login')->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('https://lake.example.test/oauth/callback', $query['redirect_uri']);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertNull($cookie->getDomain());
        }
        $this->assertSame($prior, config('bherila-auth.oauth_client.redirect_uri'));
    }
}
