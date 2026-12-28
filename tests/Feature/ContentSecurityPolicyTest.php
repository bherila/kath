<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return [
            'home' => ['/'],
            'blog' => ['/blog'],
            'category' => ['/14ers'],
            'contact' => ['/contact'],
            'wedding' => ['/wedding'],
        ];
    }

    /**
     * The policy carries a per-request nonce, so an inline script without it
     * is silently dropped by the browser (e.g. the pre-paint theme script).
     */
    #[DataProvider('pages')]
    public function test_every_inline_script_carries_the_policy_nonce(string $uri): void
    {
        $response = $this->get($uri)->assertOk();

        $header = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-([^']+)'/", $header);
        preg_match("/script-src [^;]*'nonce-([^']+)'/", $header, $match);
        $nonce = $match[1];

        preg_match_all('/<script\b([^>]*)>/i', (string) $response->getContent(), $tags);
        $inline = array_filter(
            $tags[1],
            // External scripts are allowed by 'self'; JSON data blocks never execute.
            fn (string $attrs) => ! preg_match('/\bsrc=/i', $attrs) && ! preg_match('/type="application\/json"/i', $attrs),
        );

        $this->assertNotEmpty($inline, "{$uri} renders no inline scripts; this test would pass vacuously.");
        foreach ($inline as $attrs) {
            $this->assertStringContainsString("nonce=\"{$nonce}\"", $attrs, "Inline <script{$attrs}> on {$uri} lacks the CSP nonce.");
        }
    }

    public function test_cloudflare_web_analytics_is_allowed(): void
    {
        $header = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression('/script-src [^;]*static\.cloudflareinsights\.com/', $header);
        $this->assertMatchesRegularExpression('/connect-src [^;]*cloudflareinsights\.com/', $header);
    }

    /** Puck's own style tags get the nonce from resources/js/editor/signStyles.ts. */
    public function test_the_editor_has_the_same_policy_as_every_other_page(): void
    {
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $post = Post::factory()->create();
        $policy = fn (string $uri): string => (string) preg_replace("/'nonce-[^']+'/", 'nonce', (string) $this->get($uri)->assertOk()->headers->get('Content-Security-Policy'));
        $public = $policy('/');

        $this->actingAs(User::factory()->create(['oauth_subject' => 'editor-1']));

        $this->assertSame($public, $policy("/admin/posts/{$post->slug}/editor"));
        $this->assertStringNotContainsString('unsafe-inline', $public);
    }
}
