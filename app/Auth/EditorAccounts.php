<?php

namespace App\Auth;

use App\Models\Site;
use BWH\Auth\OAuth\Login\AccountNotProvisioned;
use BWH\Auth\OAuth\Login\RelyingPartyAccounts;
use BWH\Auth\OAuth\OAuthIdentity;

/** Creates a local account at first sign-in, but only for someone on the editor list. */
class EditorAccounts extends RelyingPartyAccounts
{
    /** @return array<string, mixed> */
    public function newAccountAttributes(OAuthIdentity $identity): array
    {
        // The package asks for these before it writes anything, so a refusal saves nothing.
        if (! Site::current()->allows($identity->subject)) {
            throw new AccountNotProvisioned($identity->provider);
        }

        return parent::newAccountAttributes($identity);
    }
}
