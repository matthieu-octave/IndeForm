<?php

namespace Mowd\IndeformSso;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Client du Compte Indé'Form (connexion unique OAuth 2 + PKCE, voir docs/spec-compte-indeform.md § 4).
 * Partagé par les modules : le comportement propre à un module se règle dans config/indeform.php.
 * Appels HTTP synchrones à délai court : l'hébergement n'a pas de file d'attente.
 */
class Indeform
{
    /** Statuts de module qui donnent accès (grace = lecture seule et export). */
    public const ACCESS_STATUSES = ['trial', 'active', 'grace'];

    public static function enabled(): bool
    {
        return config('indeform.auth_mode') === 'indeform';
    }

    public static function accountUrl(string $path = 'compte'): string
    {
        return config('indeform.url').'/'.ltrim($path, '/');
    }

    /**
     * Adresse de déconnexion globale : le Compte ferme sa session, révoque les jetons et revient ici.
     * L'adresse de retour part sans « https:// » : le pare-feu de l'hébergeur (N0C) renvoie un 403
     * avant Laravel quand un paramètre contient une URL complète, et la session du Compte restait ouverte.
     */
    public static function logoutUrl(): string
    {
        return config('indeform.url').'/deconnexion?'.http_build_query(['retour' => preg_replace('#^https?://#i', '', url('/'))]);
    }

    /**
     * Adresse d'autorisation, avec state et code_verifier gardés en session.
     */
    public static function authorizeUrl(): string
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        session()->put('indeform.oauth', ['state' => $state, 'verifier' => $verifier]);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return config('indeform.url').'/oauth/authorize?'.http_build_query([
            'client_id' => config('indeform.client_id'),
            'redirect_uri' => config('indeform.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('indeform.scopes'),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * Échange le code contre des jetons.
     *
     * @return array{access_token: string, refresh_token: string, expires_in: int}|null
     */
    public static function exchangeCode(string $code, string $verifier): ?array
    {
        return self::token([
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('indeform.redirect_uri'),
            'code' => $code,
            'code_verifier' => $verifier,
        ]) ?: null;
    }

    /**
     * Renouvelle le jeton d'accès (le Compte renvoie aussi un nouveau jeton de rafraîchissement).
     *
     * @return 'ok'|'rejected'|'unreachable'
     */
    public static function refresh(Model $user): string
    {
        if (! $user->indeform_refresh_token) {
            return 'rejected';
        }
        $tokens = self::token(['grant_type' => 'refresh_token', 'refresh_token' => $user->indeform_refresh_token, 'scope' => config('indeform.scopes')]);
        if ($tokens === null) {
            return 'unreachable';
        }
        if ($tokens === false) {
            return 'rejected';
        }
        self::storeTokens($user, $tokens);

        return 'ok';
    }

    public static function storeTokens(Model $user, array $tokens): void
    {
        $user->forceFill([
            'indeform_access_token' => $tokens['access_token'],
            'indeform_refresh_token' => $tokens['refresh_token'] ?? $user->indeform_refresh_token,
            'indeform_token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
        ])->save();
    }

    public static function forgetTokens(Model $user): void
    {
        $user->forceFill(['indeform_access_token' => null, 'indeform_refresh_token' => null, 'indeform_token_expires_at' => null])->save();
    }

    /**
     * GET /api/v1/me.
     *
     * @return array{status: int, body: ?array} status 0 = Compte injoignable
     */
    public static function me(string $accessToken): array
    {
        try {
            $response = self::http()->withToken($accessToken)->get(self::apiUrl('api/v1/me'));
        } catch (ConnectionException) {
            return ['status' => 0, 'body' => null];
        }

        return ['status' => $response->status(), 'body' => $response->successful() ? $response->json() : null];
    }

    /** Statut du module de l'application dans une réponse /me (« none » s'il n'y figure pas). */
    public static function moduleStatus(array $me): string
    {
        foreach ($me['modules'] ?? [] as $module) {
            if (($module['code'] ?? null) === config('indeform.module_code')) {
                return (string) ($module['status'] ?? 'none');
            }
        }

        return 'none';
    }

    /**
     * GET /api/v1/events?after= (spec § 5.4), avec le jeton machine du module (client credentials, portée events:read).
     *
     * @return array{events: array, next_cursor: int, has_more: bool}|null null = Compte injoignable ou accès refusé
     */
    public static function events(int $after): ?array
    {
        $token = self::machineToken();
        if (! $token) {
            return null;
        }
        try {
            $response = self::http()->withToken($token)->get(self::apiUrl('api/v1/events'), ['after' => $after]);
        } catch (ConnectionException) {
            return null;
        }
        if ($response->status() === 401) {
            Cache::forget(self::MACHINE_TOKEN_KEY); // jeton expiré ou client remplacé : nouveau jeton au passage suivant
        }

        return $response->successful() && is_array($response->json('events')) ? $response->json() : null;
    }

    private const MACHINE_TOKEN_KEY = 'indeform.machine_token';

    /** Jeton machine gardé en cache jusqu'à peu avant son expiration. */
    private static function machineToken(): ?string
    {
        if ($token = Cache::get(self::MACHINE_TOKEN_KEY)) {
            return $token;
        }
        $tokens = self::token(['grant_type' => 'client_credentials', 'scope' => 'events:read']);
        if (! $tokens) {
            return null;
        }
        Cache::put(self::MACHINE_TOKEN_KEY, $tokens['access_token'], max(60, (int) ($tokens['expires_in'] ?? 3600) - 120));

        return $tokens['access_token'];
    }

    /** @return array|false|null false = refusé par le Compte, null = Compte injoignable */
    private static function token(array $params): array|false|null
    {
        try {
            $response = self::http()->asForm()->post(self::apiUrl('oauth/token'), $params + [
                'client_id' => config('indeform.client_id'),
                'client_secret' => config('indeform.client_secret'),
            ]);
        } catch (ConnectionException) {
            return null;
        }

        if ($response->serverError()) {
            return null;
        }

        return $response->successful() && $response->json('access_token') ? $response->json() : false;
    }

    /**
     * Adresse d'un appel de serveur à serveur : l'adresse interne du Compte si elle est définie
     * (liaison de service sur Vercel), sinon l'adresse publique. Les redirections du navigateur
     * (autorisation, déconnexion, liens) gardent toujours l'adresse publique.
     */
    private static function apiUrl(string $path): string
    {
        return (config('indeform.internal_url') ?: config('indeform.url')).'/'.ltrim($path, '/');
    }

    private static function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(config('indeform.timeout'));
    }
}
