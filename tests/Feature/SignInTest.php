<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'site.editors' => ['editor-1'],
            'bherila-auth.oauth_client.provider' => 'bherila',
            'bherila-auth.oauth_client.base_url' => 'https://identity.example.test',
            'bherila-auth.oauth_client.client_id' => 'test-client',
            'bherila-auth.oauth_client.client_secret' => 'test-secret',
            'bherila-auth.oauth_client.redirect_uri' => 'https://site.example.test/oauth/callback',
        ]);
    }

    public function test_an_approved_editor_can_sign_in(): void
    {
        $this->signIn('editor-1')->assertRedirect(route('admin.posts.index'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['oauth_provider' => 'bherila', 'oauth_subject' => 'editor-1']);
        $this->get('/admin/posts')->assertOk();
    }

    public function test_anyone_else_is_refused_and_nothing_is_saved(): void
    {
        $this->signIn('stranger-1')->assertForbidden()->assertSee('stranger-1');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_empty_editor_list_refuses_everyone(): void
    {
        config(['site.editors' => []]);

        $this->signIn('editor-1')->assertForbidden();
        $this->assertGuest();
    }

    public function test_a_matching_email_does_not_make_someone_an_editor(): void
    {
        User::factory()->create(['email' => 'person@example.test', 'oauth_subject' => 'editor-1']);

        $this->signIn('stranger-1')->assertForbidden();
        $this->assertGuest();
    }

    public function test_removing_an_editor_ends_their_access_at_once(): void
    {
        $editor = User::factory()->create(['oauth_subject' => 'editor-1']);
        $this->actingAs($editor)->get('/admin/posts')->assertOk();

        config(['site.editors' => []]);

        $this->get('/admin/posts')->assertForbidden();
        $this->post('/admin/posts', [])->assertForbidden();
        $this->signIn('editor-1')->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/admin/posts')->assertRedirect('/login');
        $this->post('/admin/posts', [])->assertRedirect('/login');
    }

    public function test_sign_in_is_not_offered_until_it_is_configured(): void
    {
        config(['bherila-auth.oauth_client.client_id' => null]);

        $this->get('/login')->assertNotFound();
    }

    public function test_signing_out_ends_the_session(): void
    {
        $this->signIn('editor-1');
        $this->post('/logout');

        $this->assertGuest();
    }

    /** @return TestResponse<Response> */
    private function signIn(string $subject): TestResponse
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.example.test/oauth/token' => Http::response(['access_token' => 'test-token', 'token_type' => 'Bearer']),
            'https://identity.example.test/api/oauth/user' => Http::response([
                'sub' => $subject,
                'name' => 'Test Person',
                'email' => 'person@example.test',
            ]),
        ]);

        $start = $this->get('/login')->assertRedirectContains('https://identity.example.test/oauth/authorize?');
        parse_str((string) parse_url((string) $start->headers->get('Location'), PHP_URL_QUERY), $query);

        return $this->get('/oauth/callback?'.http_build_query(['code' => 'test-code', 'state' => $query['state']]));
    }
}
