<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** An editor. The sign-in provider's account ID identifies them, never their email. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $fillable = ['name', 'email', 'password', 'email_verified_at'];

    protected $hidden = ['password', 'remember_token'];

    /** Read on every admin request, so removing an ID from the list takes effect at once. */
    public function isEditor(): bool
    {
        return $this->oauth_provider === config('bherila-auth.oauth_client.provider')
            && is_string($this->oauth_subject)
            && Site::current()->allows($this->oauth_subject);
    }

    /** A browser storage namespace, never a credential. */
    public function draftOwner(): string
    {
        return hash('sha256', json_encode([Site::currentId(), $this->getKey(), $this->oauth_provider, $this->oauth_subject], JSON_THROW_ON_ERROR));
    }

    /** Asked by the sign-in package before it starts a session. */
    public function canLogin(): bool
    {
        return $this->isEditor();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }
}
