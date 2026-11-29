<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Client;

/**
 * Client OAuth d'un module de la suite (Laravel Passport).
 * Les modules Indé'Form sont des clients internes : pas d'écran de consentement.
 */
class OAuthClient extends Client
{
    protected $table = 'oauth_clients';

    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return Module::where('oauth_client_id', $this->getKey())->exists();
    }
}
