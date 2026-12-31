<?php

namespace Tests\Feature;

use App\Health\ContentHealth;
use App\Health\ExternalProbe;
use App\Health\PublicTransport;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('UTC')->setDate(2027, 3, 1)->setTime(12, 0));
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'writer']);
        $this->mock(PublicTransport::class)->shouldNotReceive('addresses', 'head');
    }

    public function test_the_scheduled_badge_refresh_skips_completed_days_and_manual_reviews_still_refresh(): void
    {
        Post::factory()->create(['html' => '<img src="/photo" alt="">']);
        $this->artisan('health:check-links')->assertSuccessful();
        $count = ContentHealth::openCount();
        $this->assertGreaterThan(0, $count);

        Post::factory()->create(['html' => '<img src="/second" alt="">']);
        $this->travel(15)->minutes();
        $this->artisan('health:check-links')->assertSuccessful();
        $this->assertSame($count, ContentHealth::openCount());

        $this->actingAs($this->editor)->get('/admin/health')->assertOk();
        $this->assertSame($count + 1, ContentHealth::openCount());
    }

    public function test_only_editors_can_read_ignore_and_restore_an_issue(): void
    {
        Post::factory()->create(['html' => '<img src="/photo" alt="">']);
        $path = '/admin/health/'.str_repeat('a', 64);
        $this->get('/admin/health')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->get('/admin/health')->assertForbidden();
        $this->post($path)->assertForbidden();
        $this->delete($path)->assertForbidden();
        $this->actingAs($this->editor);
        $this->post($path)->assertNotFound();
        $page = $this->get('/admin/health')->assertOk()->assertSee('Missing alt text')->assertSee('Add alt text');
        $id = array_key_first($page->viewData('open'));
        $this->post('/admin/health/'.$id)->assertRedirect('/admin/health');
        $this->get('/admin/health')->assertSee('All clear')->assertSee('Undo ignore');
        $this->delete('/admin/health/'.$id)->assertRedirect('/admin/health');
        $this->get('/admin/health')->assertDontSee('All clear')->assertSee('Ignore');
    }

    public function test_only_live_incoming_links_count_and_typed_paths_follow_public_redirects(): void
    {
        $this->actingAs($this->editor);
        $home = Post::factory()->create(['page_path' => '/', 'title' => 'My home']);
        $moved = Post::factory()->create(['page_path' => '/old']);
        $moved->forceFill(['page_path' => '/new'])->save();
        $target = Post::factory()->create(['page_path' => '/linked']);
        $alone = Post::factory()->create(['page_path' => '/alone', 'title' => 'No links', 'html' => '<a href="/alone">Self</a>']);
        Post::factory()->draft()->create(['page_path' => '/unpublished', 'draft_html' => '<a href="/alone">Draft only</a>']);
        $home->forceFill(['html' => '<a href="/old?source=directory#pack">Pack</a><a href="/blog">Posts</a><a href="/backpacking">Trips</a><a href="#title">Top</a><a href="mailto:info@example.test">Email</a><a data-page="'.$target->id.'">Here</a>'])->save();
        Post::factory()->create(['title' => 'Linked from a dynamic list']);
        $this->get('/admin/health')->assertSee('No links')->assertSee('Unlinked page')
            ->assertDontSee('My home')->assertDontSee('Broken link')->assertDontSee('Linked from a dynamic list')->assertDontSee('Sample trip');
        $alone->forceFill(['html' => '<a href="/unpublished">Draft</a><a href="/missing">Gone</a>'])->save();
        $this->get('/admin/health')->assertSee('Broken link')->assertSee('/unpublished')->assertSee('/missing')->assertSee('Edit link');
    }

    public function test_a_draft_can_have_local_issues_but_never_generates_outbound_traffic(): void
    {
        $draft = Post::factory()->draft()->create(['draft_html' => '<section><img alt="Photo 1" src="/test"><a href="/gone">Lost</a><a href="https://draft.example.test/path">Private</a></section>']);
        $this->artisan('health:check-links')->assertSuccessful();
        $this->actingAs($this->editor)->get('/admin/health')->assertSee('Missing alt text')->assertSee('/gone')->assertDontSee('draft.example.test');
        $this->assertDatabaseCount('external_link_checks', 0);
        $draft->saveDraft([], '', 0);
        $this->get('/admin/health')->assertSee('All clear');
    }

    public function test_private_changes_reset_the_clock_without_touching_the_public_timestamp(): void
    {
        $this->actingAs($this->editor);
        $post = Post::factory()->create();
        $draft = Post::factory()->draft()->create(['title' => 'An old draft']);
        $this->travel(20)->days();
        $post->saveDraft([], '', 0);
        $this->assertTrue($post->updated_at->equalTo($post->refresh()->updated_at));
        $this->get('/admin/health')->assertSee('An old draft')->assertDontSee('Sample trip');
        $draft->saveDetails(['title' => 'Recently edited'] + $draft->details(), 0);
        $this->get('/admin/health')->assertSee('All clear');
        $this->travel(14)->days();
        $this->get('/admin/health')->assertSee('Recently edited')->assertSee('Sample trip')->assertSee('Review changes');
    }

    public function test_only_three_consecutive_failed_days_count_and_a_success_clears_the_row(): void
    {
        $this->actingAs($this->editor);
        Post::factory()->count(2)->create(['html' => '<a href="https://public.example.test/missing#top">Story</a>']);
        $this->get('/admin/health')->assertSee('No scheduled check yet');
        $transport = $this->mock(PublicTransport::class);
        $transport->shouldReceive('addresses')->times(5)->with('public.example.test')->andReturn(['93.184.216.34']);
        $transport->shouldReceive('head')->times(5)->with('https://public.example.test/missing', '93.184.216.34')
            ->andReturn([404, null], [404, null], [404, null], [404, null], [200, null]);
        foreach ([0, 0, 2, 1] as $advance) {
            $this->travel($advance)->days();
            $this->artisan('health:check-links')->assertSuccessful();
            $this->get('/admin/health')->assertDontSee('public.example.test');
        }
        $this->travel(1)->day();
        $this->artisan('health:check-links')->assertSuccessful();
        $this->assertSame(2, ContentHealth::openCount());
        $this->get('/admin/health')->assertSee('public.example.test/missing')->assertSee('3 days')->assertSee('Last external check');
        $this->assertDatabaseCount('external_link_checks', 1);
        $this->travel(1)->day();
        $this->artisan('health:check-links')->assertSuccessful();
        $this->get('/admin/health')->assertSee('All clear')->assertDontSee('public.example.test');
    }

    public function test_checks_are_batched_deduplicated_and_pruned_after_withdrawal(): void
    {
        $html = '';
        foreach (range(1, 12) as $index) {
            $html .= '<a href="https://public.example.test/'.$index.'">Read</a>';
        }
        $entry = Post::factory()->create(['html' => $html]);
        $transport = $this->mock(PublicTransport::class);
        $transport->shouldReceive('addresses')->times(12)->andReturn(['93.184.216.34']);
        $transport->shouldReceive('head')->times(12)->andReturn([200, null]);
        $this->artisan('health:check-links')->assertSuccessful();
        $this->assertDatabaseCount('external_link_checks', 10);
        $this->artisan('health:check-links')->assertSuccessful();
        $this->assertDatabaseCount('external_link_checks', 12);
        $entry->withdraw();
        $this->travel(1)->day();
        $this->artisan('health:check-links')->assertSuccessful();
        $this->assertDatabaseCount('external_link_checks', 0);
    }

    public function test_probes_stop_after_three_redirects_and_recheck_dns_even_on_the_same_host(): void
    {
        $transport = $this->mock(PublicTransport::class);
        $transport->shouldReceive('addresses')->times(5)->andReturn(['93.184.216.34'], ['93.184.216.34'], ['93.184.216.34'], ['93.184.216.34'], ['169.254.169.254']);
        $transport->shouldReceive('head')->times(4)->andReturn([301, '/relative']);
        $probe = app(ExternalProbe::class);
        $this->assertFalse($probe->reachable('https://public.example.test/'));
        $this->assertFalse($probe->reachable('https://public.example.test/'));
    }

    public function test_local_destinations_and_redirects_to_nonpublic_addresses_are_refused(): void
    {
        $transport = $this->mock(PublicTransport::class);
        $transport->shouldReceive('addresses')->once()->with('public.example.test')->andReturn(['93.184.216.34']);
        $transport->shouldReceive('addresses')->once()->with('internal.example.test')->andReturn(['93.184.216.34', '10.0.0.1']);
        $transport->shouldReceive('head')->once()->with('https://public.example.test/', '93.184.216.34')
            ->andReturn([302, 'https://internal.example.test/']);
        $probe = app(ExternalProbe::class);
        foreach (['file:///tmp/name', 'http://127.0.0.1/', 'http://[::1]/', 'https://localhost/', 'https://router.local/', 'https://public.example.test:8443/', 'https://user@public.example.test/', 'https://public.example.test/'] as $url) {
            $this->assertFalse($probe->reachable($url));
        }
    }
}
