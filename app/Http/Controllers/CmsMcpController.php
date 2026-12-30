<?php

namespace App\Http\Controllers;

use App\Mcp\CmsTools;
use App\Models\Site;
use App\Models\User;
use Bherila\McpLaravelBridge\Http\McpHttpPolicy;
use Bherila\McpLaravelBridge\Http\McpHttpSecurityMiddleware;
use Bherila\McpLaravelBridge\Http\SdkMiddlewareProfile;
use Bherila\McpLaravelBridge\Http\StreamableHttpResponder;
use Bherila\McpLaravelBridge\Mcp\CredentialSessionNamespace;
use BWH\Auth\OAuth\Introspection\OAuthIntrospectionException;
use BWH\Auth\OAuth\Introspection\OAuthTokenIntrospector;
use BWH\Auth\OAuth\Introspection\OAuthTokenValidationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CmsMcpController
{
    private const RESOURCE = '/api/v1/mcp';

    private const METADATA = '/.well-known/oauth-protected-resource'.self::RESOURCE;

    public function metadata(Request $request): Response
    {
        $registration = $this->registration($request);

        return response()->json([
            'resource' => $registration['resource'],
            'authorization_servers' => [$registration['issuer']],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => config('cms-mcp.writes') === true ? CmsTools::PUBLISH : CmsTools::READ,
        ], headers: ['Cache-Control' => 'no-store']);
    }

    public function serve(Request $request): Response
    {
        $registration = $this->registration($request);
        $policy = new McpHttpPolicy(
            allowedOrigins: config('cms-mcp.origins'),
            allowedHosts: [McpHttpPolicy::hostFromUrl(Site::urlRoot())],
        );

        return (new McpHttpSecurityMiddleware($policy))->handle($request,
            fn (Request $request) => $this->dispatch($request, $registration, $policy));
    }

    /** The trusted host selects a configured registration. A token can never select a site. */
    private function registration(Request $request): array
    {
        $root = Site::urlRoot();
        abort_unless(config('cms-mcp.enabled') === true && $root === $request->getSchemeAndHttpHost(), 404);
        $resource = $root.self::RESOURCE;
        $registration = config('bherila-auth.oauth_resource_server');
        $issuer = rtrim((string) config('bherila-auth.oauth_client.base_url'), '/');
        abort_unless($issuer !== '' && $registration['issuer'] === $issuer, 404);
        if ($registration['resource'] !== $resource) {
            $credentials = config('cms-mcp.resources')[$resource] ?? null;
            abort_unless(is_array($credentials), 404);
            $registration['resource'] = $resource;
            $registration['client_id'] = $credentials['client_id'] ?? null;
            $registration['client_secret'] = $credentials['client_secret'] ?? null;
        }
        foreach (['client_id', 'client_secret', 'introspection_endpoint'] as $key) {
            abort_unless(is_string($registration[$key]) && trim($registration[$key]) !== '', 404);
        }

        return $registration;
    }

    private function dispatch(Request $request, array $registration, McpHttpPolicy $policy): Response
    {
        $challenge = 'Bearer resource_metadata="'.Site::urlRoot().self::METADATA.'", scope="'.implode(' ', CmsTools::READ).'"';
        $unauthorized = response()->json(['error' => 'invalid_token'], 401, ['WWW-Authenticate' => $challenge]);
        if (count($request->headers->all('Authorization')) !== 1 ||
            ! preg_match('/^Bearer +([a-zA-Z0-9._~+\/-]+=*)$/iD', $request->header('Authorization', ''), $matches)) {
            return $unauthorized;
        }
        $previous = config('bherila-auth.oauth_resource_server');
        try {
            config(['bherila-auth.oauth_resource_server' => $registration]);
            $token = app(OAuthTokenIntrospector::class)->introspect($matches[1]);
        } catch (OAuthTokenValidationException) {
            return $unauthorized;
        } catch (OAuthIntrospectionException) {
            return response()->json(['error' => 'temporarily_unavailable'], 503);
        } finally {
            config(['bherila-auth.oauth_resource_server' => $previous]);
        }
        if (! $token->active || ! $token->subject || ! $token->clientId) {
            return $unauthorized;
        }
        if (array_diff(CmsTools::READ, $token->scopes)) {
            return response()->json(['error' => 'insufficient_scope'], 403, ['WWW-Authenticate' => $challenge.', error="insufficient_scope"']);
        }
        $user = User::where('oauth_provider', config('bherila-auth.oauth_client.provider'))
            ->where('oauth_subject', $token->subject)->first();
        if (! $user || $user->oauth_subject !== $token->subject || ! $user->isEditor()) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        return app(StreamableHttpResponder::class)->run(
            request: $request,
            server: (new CmsTools($user, $token))->server(),
            middleware: SdkMiddlewareProfile::forHardenedLaravelEdge(),
            maxBodyBytes: $policy->maxRequestBodyBytes,
            principal: CredentialSessionNamespace::principal($request),
        );
    }
}
