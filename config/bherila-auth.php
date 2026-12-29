<?php

use App\Auth\EditorAccounts;

/*
 * Sign-in happens at the identity provider. This site has no passwords, so the
 * package's own sign-in routes stay off. Other settings use the package defaults.
 */

return [

    'routes' => [
        'enabled' => false,
        'confirm_password' => false,
        'passkeys' => false,
        'password_resets' => false,
        'change_password' => false,
        'two_factor' => false,
    ],

    'oauth_login' => [
        'accounts' => EditorAccounts::class,
    ],

    'oauth_client' => [
        'provider' => env('OAUTH_PROVIDER', 'bherila'),
        'base_url' => env('OAUTH_PROVIDER_URL', 'https://id.bherila.net'),
        'client_id' => env('OAUTH_CLIENT_ID'),
        'client_secret' => env('OAUTH_CLIENT_SECRET'),
        'redirect_uri' => env('OAUTH_REDIRECT_URI', rtrim((string) env('APP_URL'), '/').'/oauth/callback'),
        'scope' => env('OAUTH_SCOPE', 'identity:read'),
        'authorize_path' => '/oauth/authorize',
        'token_path' => '/oauth/token',
        'identity_path' => '/api/oauth/user',
        'end_session_path' => '/oauth/end-session',
    ],

];
