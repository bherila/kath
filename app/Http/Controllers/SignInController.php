<?php

namespace App\Http\Controllers;

use App\Models\User;
use BWH\Auth\Http\Controllers\RelyingPartyLoginController;
use BWH\Auth\OAuth\OAuthClient;
use BWH\Auth\OAuth\OAuthIdentity;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SignInController extends RelyingPartyLoginController
{
    public function redirect(Request $request, OAuthClient $oauth): Response
    {
        abort_unless(OAuthClient::isConfigured(), 404);

        return parent::redirect($request, $oauth);
    }

    protected function landingUrl(Request $request, Authenticatable $account): string
    {
        return route('admin.posts.index');
    }

    protected function unknownIdentityResponse(Request $request, OAuthIdentity $identity): Response
    {
        return $this->notAnEditor($identity->subject);
    }

    protected function disabledAccountResponse(Request $request, Authenticatable $account): Response
    {
        /** @var User $account */
        return $this->notAnEditor((string) $account->oauth_subject);
    }

    /** Shows people their own account ID, which is what the editor list needs. */
    private function notAnEditor(string $subject): Response
    {
        return response()->view('auth.not-an-editor', ['subject' => $subject], 403)
            ->header('Cache-Control', 'no-store');
    }
}
