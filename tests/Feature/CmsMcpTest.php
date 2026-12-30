<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\TripRecords;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class CmsMcpTest extends TestCase
{
    use RefreshDatabase;

    private const URI = '/api/v1/mcp';

    private const METADATA = '/.well-known/oauth-protected-resource/api/v1/mcp';

    private string $resource;

    private array $claims;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resource = Site::urlRoot().self::URI;
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        config([
            'site.editors' => ['writer'],
            'bherila-auth.oauth_client.provider' => 'bherila',
            'bherila-auth.oauth_client.base_url' => 'https://id.example.test',
            'bherila-auth.oauth_resource_server' => [
                'issuer' => 'https://id.example.test',
                'introspection_endpoint' => 'https://id.example.test/oauth/introspect',
                'resource' => $this->resource, 'client_id' => 'site', 'client_secret' => 'synthetic',
            ],
            'cms-mcp.enabled' => true, 'cms-mcp.writes' => true, 'cms-mcp.publish' => true,
        ]);
        $this->claims = [
            'active' => true, 'sub' => 'writer', 'client_id' => 'editor',
            'iss' => 'https://id.example.test', 'exp' => now()->addHour()->timestamp,
            'aud' => [$this->resource], 'resource' => $this->resource,
            'scope' => 'mcp:use cms:read cms:write cms:publish',
        ];
        Http::preventStrayRequests();
        Http::fake(['https://id.example.test/oauth/introspect' => fn () => Http::response($this->claims)]);
    }

    private function rpc(?string $name = null, array $args = [], ?string $resource = null, array $headers = []): TestResponse
    {
        return $this->postJson($resource ?? $this->resource, [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $name ? 'tools/call' : 'tools/list',
            'params' => $name ? ['name' => $name, 'arguments' => (object) $args] : (object) [],
        ], $headers + [
            'Authorization' => 'Bearer synthetic', 'MCP-Protocol-Version' => '2025-06-18',
            'Accept' => 'application/json, text/event-stream',
        ]);
    }

    private function toolResult(string $name, array $args): array
    {
        $result = $this->rpc($name, $args)->assertOk()->json();
        self::assertArrayHasKey('result', $result, json_encode($result));
        self::assertFalse($result['result']['isError'] ?? false, json_encode($result));

        return json_decode($result['result']['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
    }

    private function confirm(array $preview): array
    {
        return ['preview_id' => $preview['preview_id'], 'confirm' => true];
    }

    public function test_browser_login_cannot_replace_opt_in_and_exact_oauth_registration(): void
    {
        $this->actingAs($this->editor);
        config(['cms-mcp.enabled' => false]);
        $this->rpc()->assertNotFound();
        $this->get(self::METADATA)->assertNotFound();
        config(['cms-mcp.enabled' => true]);
        $this->get(self::METADATA)->assertOk()->assertJsonPath('resource', $this->resource);
        $this->postJson(self::URI, ['method' => 'tools/list'])->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->rpc(headers: ['Origin' => 'https://untrusted.example.test'])->assertForbidden();
        $this->rpc(resource: $this->resource.'?access_token=synthetic')->assertStatus(400);
        config(['bherila-auth.oauth_resource_server.issuer' => 'https://other.example.test']);
        $this->rpc()->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_draft_only_site_never_advertises_or_dispatches_publication_even_with_extra_token_scopes(): void
    {
        config(['cms-mcp.publish' => false]);
        $this->get(self::METADATA)->assertOk()->assertJsonPath('scopes_supported', ['mcp:use', 'cms:read', 'cms:write']);
        $names = array_column($this->rpc()->assertOk()->json('result.tools'), 'name');
        self::assertSame(['cms.list', 'cms.get', 'cms.preview_draft', 'cms.save_draft'], $names);
        $post = Post::factory()->draft()->create();
        $target = ['kind' => 'post', 'id' => $post->id];
        $draft = ['blocks' => [], 'html' => ''];
        $preview = $this->toolResult('cms.preview_draft', $target + ['revision' => 0, 'draft' => $draft]);
        $this->toolResult('cms.save_draft', $this->confirm($preview));
        $this->rpc('cms.preview_publish', $target + ['revision' => 1])->assertJsonPath('error.code', -32602);
        $this->rpc('cms.publish', $this->confirm($preview))->assertJsonPath('error.code', -32602);
        self::assertFalse($post->fresh()->isPublished());

        config(['cms-mcp.writes' => false, 'cms-mcp.publish' => true]);
        $this->get(self::METADATA)->assertOk()->assertJsonPath('scopes_supported', ['mcp:use', 'cms:read']);
        $this->rpc()->assertOk()->assertJsonCount(2, 'result.tools');
    }

    public function test_tool_registry_rechecks_bearer_and_editor_grants_on_every_request(): void
    {
        $this->claims['scope'] = 'cms:read';
        $this->rpc()->assertForbidden();
        $this->claims['scope'] = 'mcp:use cms:read';
        $this->rpc()->assertOk()->assertJsonCount(2, 'result.tools')->assertJsonPath('result.tools.0.name', 'cms.list');
        $this->rpc('cms.save_draft')->assertJsonPath('error.code', -32602);
        $this->claims['scope'] .= ' cms:write';
        $this->rpc()->assertOk()->assertJsonCount(4, 'result.tools');
        $this->claims['scope'] .= ' cms:publish';
        $this->rpc()->assertOk()->assertJsonCount(6, 'result.tools');
        config(['cms-mcp.writes' => false]);
        $this->rpc()->assertOk()->assertJsonCount(2, 'result.tools');
        config(['site.editors' => []]);
        $this->rpc()->assertForbidden();
        $this->claims['active'] = false;
        $this->rpc()->assertUnauthorized();
    }

    public function test_reviewed_draft_and_publication_are_separate_single_use_audited_operations(): void
    {
        $post = Post::factory()->draft()->create(['page_path' => '/stories'])->refresh();
        $target = ['kind' => 'page', 'id' => $post->id];
        self::assertSame('Sample trip', $this->toolResult('cms.list', ['kind' => 'page'])['items'][0]['title']);
        $original = $this->toolResult('cms.get', $target);
        $draft = ['blocks' => [['type' => 'Markdown', 'props' => ['id' => 's', 'text' => 'Stories']]], 'html' => '<p>Stories</p><script>alert(1)</script>'];
        $preview = $this->toolResult('cms.preview_draft', $target + ['revision' => $original['revision'], 'draft' => $draft]);
        self::assertSame('<p>Stories</p>', $preview['proposed']['html']);
        self::assertNull($post->fresh()->draft);
        $args = $this->confirm($preview);
        $this->rpc('cms.save_draft', ['confirm' => false] + $args)->assertJsonPath('error.code', -32602);
        $this->rpc('cms.publish', $args)->assertJsonPath('result.isError', true);
        $this->claims['client_id'] = 'other';
        $this->rpc('cms.save_draft', $args)->assertJsonPath('result.isError', true);
        $this->claims['client_id'] = 'editor';
        $saved = $this->toolResult('cms.save_draft', $args);
        self::assertSame(1, $saved['revision']);
        self::assertFalse($post->fresh()->isPublished());
        $this->rpc('cms.save_draft', $args)->assertJsonPath('result.isError', true);
        $publication = $this->toolResult('cms.preview_publish', $target + ['revision' => 1]);
        $this->toolResult('cms.publish', $this->confirm($publication));
        self::assertSame('<p>Stories</p>', $post->fresh()->html);
        $this->assertDatabaseCount('cms_mcp_changes', 2);
        $this->assertDatabaseHas('cms_mcp_changes', ['site_id' => Site::currentId(), 'user_id' => $this->editor->id, 'client_id' => 'editor', 'action' => 'save', 'receipt' => $saved['receipt']]);
    }

    public function test_an_editor_on_two_sites_still_needs_the_exact_resource_and_cannot_share_previews(): void
    {
        $page = Post::factory()->draft()->create(['page_path' => '/notes']);
        $target = ['kind' => 'page', 'id' => $page->id];
        $preview = $this->toolResult('cms.preview_publish', $target + ['revision' => 0]);

        $site = Site::provision('lake.example.test', ['writer'], ['www.lake.example.test']);
        $other = $site->origin().self::URI;
        $this->rpc(resource: $other)->assertNotFound();
        $this->rpc(resource: 'https://www.lake.example.test'.self::URI)->assertNotFound();
        config(['cms-mcp.resources' => [$other => ['client_id' => 'lake', 'client_secret' => 'fixture']]]);
        $this->rpc(resource: $other)->assertUnauthorized();
        $this->claims['resource'] = $other;
        $this->rpc(resource: $other)->assertUnauthorized();
        $this->claims['aud'] = [$other];
        $this->rpc('cms.get', $target, $other)->assertOk()->assertJsonPath('result.isError', true);
        $this->rpc('cms.publish', $this->confirm($preview), $other)->assertJsonPath('result.isError', true);
        self::assertSame($this->resource, config('bherila-auth.oauth_resource_server.resource'));
        $this->assertDatabaseCount('cms_mcp_changes', 0);
    }

    public function test_older_expired_or_revoked_previews_cannot_be_applied(): void
    {
        $post = Post::factory()->draft()->create();
        $target = ['kind' => 'post', 'id' => $post->id, 'revision' => 0];
        $args = $this->confirm($this->toolResult('cms.preview_publish', $target));
        config(['site.editors' => []]);
        $this->rpc('cms.publish', $args)->assertForbidden();
        config(['site.editors' => ['writer']]);
        $this->travel(11)->minutes();
        $this->rpc('cms.publish', $args)->assertJsonPath('result.isError', true);
        $args = $this->confirm($this->toolResult('cms.preview_publish', $target));
        $post->saveDraft([], '', 0);
        $this->rpc('cms.publish', $args)->assertJsonPath('result.isError', true);
        self::assertFalse($post->fresh()->isPublished());
        $this->assertDatabaseCount('cms_mcp_changes', 0);
    }

    public function test_shared_component_review_includes_impacted_pages_and_expires_on_change(): void
    {
        $part = LayoutPart::where('code', 'footer')->sole();
        $target = ['kind' => 'component', 'id' => $part->id];
        $draft = ['name' => 'Footer', 'nodes' => [['kind' => 'text', 'text' => 'From the hills']]];
        $preview = $this->toolResult('cms.preview_draft', $target + ['revision' => $part->revision, 'draft' => $draft]);
        $saved = $this->toolResult('cms.save_draft', $this->confirm($preview));
        $post = Post::factory()->create(['page_path' => '/about']);
        $publication = $this->toolResult('cms.preview_publish', $target + ['revision' => $saved['revision']]);
        self::assertTrue($publication['usage']['siteWide']);
        self::assertSame('/about', $publication['usage']['pages'][$post->id]['url']);
        Post::factory()->create(['page_path' => '/story']);
        $this->rpc('cms.publish', $this->confirm($publication))->assertJsonPath('result.isError', true);
        self::assertNotSame($draft['nodes'], $part->fresh()->published);
        $fresh = $this->toolResult('cms.preview_publish', $target + ['revision' => $saved['revision']]);
        $this->toolResult('cms.publish', $this->confirm($fresh));
        self::assertSame($draft['nodes'], $part->fresh()->published);
    }

    public function test_collection_and_item_saves_use_existing_field_ids_and_optimistic_schema_checks(): void
    {
        $catalog = app(Catalog::class);
        $schema = CmsCollection::where('system_key', 'peaks')->sole();
        $peak = $catalog->saveItem($schema, null, ['values' => ['title' => 'Peak', 'elevation' => 1000]], 0, $this->editor);
        $target = ['kind' => 'item', 'id' => $peak->id];
        $draft = ['slug' => 'peak', 'values' => ['title' => 'Peak', 'elevation' => 2000]];
        $preview = $this->toolResult('cms.preview_draft', $target + ['revision' => $peak->revision, 'draft' => $draft]);
        $schemaTarget = ['kind' => 'collection', 'id' => $schema->id];
        $new = $schema->draft;
        $new['name'] = 'Summits';
        $edit = $this->toolResult('cms.preview_draft', $schemaTarget + ['revision' => $schema->revision, 'draft' => $new]);
        $saved = $this->toolResult('cms.save_draft', $this->confirm($edit));
        $release = $this->toolResult('cms.preview_publish', $schemaTarget + ['revision' => $saved['revision']]);
        $this->toolResult('cms.publish', $this->confirm($release));
        self::assertSame('Summits', $schema->fresh()->live['name']);
        $this->rpc('cms.save_draft', $this->confirm($preview))->assertJsonPath('result.isError', true);
        $preview = $this->toolResult('cms.preview_draft', $target + ['revision' => $peak->revision, 'draft' => $draft]);
        $saved = $this->toolResult('cms.save_draft', $this->confirm($preview));
        $release = $this->toolResult('cms.preview_publish', $target + ['revision' => $saved['revision']]);
        $this->toolResult('cms.publish', $this->confirm($release));
        self::assertSame(2000, (int) $peak->fresh()->live['values']['elevation']);
        $this->assertDatabaseCount('cms_mcp_changes', 4);
    }

    public function test_trips_can_only_publish_through_posts_even_if_an_item_id_is_known(): void
    {
        $trip = Post::factory()->draft()->create(['collection_values' => ['peaks' => []]]);
        $trip->refresh();
        TripRecords::sync($trip, $this->editor);
        $item = CmsItem::where('post_id', $trip->id)->sole();
        $target = ['kind' => 'item', 'id' => $item->id, 'revision' => $item->revision];
        $this->rpc('cms.preview_publish', $target)->assertJsonPath('result.isError', true);
        $this->rpc('cms.preview_draft', $target + ['draft' => $item->draft])->assertJsonPath('result.isError', true);
        $this->rpc('cms.preview_publish', ['kind' => 'collection', 'id' => $item->collection_id, 'revision' => $item->collection->revision])
            ->assertJsonPath('result.isError', true);
        $release = $this->toolResult('cms.preview_publish', ['kind' => 'post', 'id' => $trip->id, 'revision' => 0]);
        $this->toolResult('cms.publish', $this->confirm($release));
        self::assertTrue($trip->fresh()->isPublished());
        self::assertSame($trip->title, $item->fresh()->live['values']['title']);
        $this->assertDatabaseCount('cms_mcp_changes', 1);
    }

    public function test_paginated_reads_return_editor_fields_without_installation_or_user_metadata(): void
    {
        $first = Post::factory()->create(['title' => 'First']);
        $second = Post::factory()->draft()->create(['title' => 'Second']);
        Post::factory()->create(['page_path' => '/notes']);
        $list = $this->toolResult('cms.list', ['kind' => 'post', 'limit' => 1]);
        self::assertSame($first->id, $list['next_after']);
        self::assertSame(['id', 'revision', 'kind', 'title', 'published'], array_keys($list['items'][0]));
        $next = $this->toolResult('cms.list', ['kind' => 'post', 'after' => $list['next_after']]);
        self::assertSame(['Second'], array_column($next['items'], 'title'));
        self::assertNull($next['next_after']);
        $post = $this->toolResult('cms.get', ['kind' => 'post', 'id' => $second->id]);
        self::assertSame(['site', 'id', 'revision', 'kind', 'title', 'published', 'draft', 'details', 'live'], array_keys($post));
        self::assertNull($post['live']);
        self::assertStringNotContainsString($this->editor->email, json_encode($post));
        $this->rpc('cms.list', ['kind' => 'post', 'site_id' => 1])->assertJsonPath('error.code', -32602);
    }

    public function test_only_the_bridge_handles_preflights_and_batched_calls_are_rejected(): void
    {
        $headers = ['Origin' => 'https://app.example.test', 'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Accept, Authorization, Content-Type'];
        $this->options($this->resource, [], $headers)->assertHeaderMissing('Access-Control-Allow-Origin');
        config(['cms-mcp.origins' => [$headers['Origin']]]);
        $this->options($this->resource, [], $headers)->assertHeader('Access-Control-Allow-Origin', $headers['Origin']);
        $this->postJson($this->resource, [['method' => 'tools/list']])->assertBadRequest();
        Http::assertNothingSent();
    }

    public function test_invalid_drafts_do_not_reach_storage_or_leak_application_errors(): void
    {
        $post = Post::factory()->draft()->create();
        $target = ['kind' => 'post', 'id' => $post->id, 'revision' => 0];
        $draft = ['blocks' => [['type' => 'Unknown', 'props' => ['id' => 's']]], 'html' => '<p>Story</p>'];
        $this->rpc('cms.preview_draft', $target + ['draft' => $draft])->assertJsonPath('result.isError', true)
            ->assertDontSee('Exception')->assertDontSee('SQLSTATE');
        $draft = ['blocks' => [], 'html' => '', 'site_id' => 2];
        $this->rpc('cms.preview_draft', $target + ['draft' => $draft])->assertJsonPath('result.isError', true);
        self::assertNull($post->fresh()->draft);
        $this->assertDatabaseCount('cms_mcp_changes', 0);
    }
}
