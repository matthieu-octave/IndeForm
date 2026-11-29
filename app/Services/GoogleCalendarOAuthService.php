<?php

namespace App\Services;

use App\Models\CalendarConnection;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Oauth2;
use RuntimeException;

class GoogleCalendarOAuthService
{
    public function isConfigured(): bool
    {
        return filled(config('services.google_calendar.client_id'))
            && filled(config('services.google_calendar.client_secret'))
            && filled(config('services.google_calendar.redirect_uri'));
    }

    public function authorizationUrl(string $state, ?string $verifier = null): string
    {
        $client = $this->baseClient();
        $client->setState($state);

        $pkce = $verifier ? [
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ] : [];

        return $client->createAuthUrl(null, $pkce);
    }

    public function connect(string $authorizationCode, string $verifier, int $userId): CalendarConnection
    {
        $client = $this->baseClient();
        $token = $client->fetchAccessTokenWithAuthCode($authorizationCode, $verifier);

        if (isset($token['error']) || blank($token['access_token'] ?? null)) {
            throw new RuntimeException($token['error_description'] ?? 'Google a refusé l’autorisation demandée.');
        }

        $identity = (new Oauth2($client))->userinfo->get();
        $account = $identity->getId();
        $calendarId = config('services.google_calendar.calendar_id', 'primary');
        $existingConnection = CalendarConnection::forUser($userId)->where('provider', 'google_calendar')->first();
        $refreshToken = $token['refresh_token'] ?? ($existingConnection?->account_key === $account ? $existingConnection?->refresh_token : null);
        $sameCalendar = $existingConnection?->account_key === $account && $existingConnection?->calendar_id === $calendarId;

        if (blank($refreshToken) || blank($account)) {
            throw new RuntimeException('Google n’a pas fourni de jeton de renouvellement. Reconnectez le compte en acceptant de nouveau les autorisations.');
        }

        return CalendarConnection::forUser($userId)->updateOrCreate(
            ['provider' => 'google_calendar'],
            [
                'email' => $identity->getEmail(),
                'account_key' => $account,
                'calendar_id' => $calendarId,
                'last_synced_at' => $sameCalendar ? $existingConnection->last_synced_at : null,
                'auto_import' => $sameCalendar && $existingConnection->auto_import,
                'access_token' => $token['access_token'],
                'refresh_token' => $refreshToken,
                'token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
            ],
        );
    }

    public function authenticatedClient(CalendarConnection $connection): GoogleClient
    {
        $client = $this->baseClient();

        if (! $connection->token_expires_at || $connection->token_expires_at->isBefore(now()->addMinute())) {
            if (blank($connection->refresh_token)) {
                throw new RuntimeException('Le jeton Google ne peut pas être renouvelé. Reconnectez Google Agenda.');
            }

            $token = $client->fetchAccessTokenWithRefreshToken($connection->refresh_token);

            if (isset($token['error']) || blank($token['access_token'] ?? null)) {
                throw new RuntimeException($token['error_description'] ?? 'Le jeton Google n’a pas pu être renouvelé.');
            }

            $connection->update([
                'access_token' => $token['access_token'],
                'refresh_token' => $token['refresh_token'] ?? $connection->refresh_token,
                'token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
            ]);
        }

        $client->setAccessToken([
            'access_token' => $connection->access_token,
            'refresh_token' => $connection->refresh_token,
            'created' => now()->timestamp,
            'expires_in' => max(1, $connection->token_expires_at->timestamp - now()->timestamp),
        ]);

        return $client;
    }

    private function baseClient(): GoogleClient
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Les identifiants OAuth Google Agenda ne sont pas configurés.');
        }

        $client = new GoogleClient;
        $client->setApplicationName('Form’Pilot · Indé’Form');
        $client->setClientId(config('services.google_calendar.client_id'));
        $client->setClientSecret(config('services.google_calendar.client_secret'));
        $client->setRedirectUri(config('services.google_calendar.redirect_uri'));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);
        $client->setScopes([
            GoogleCalendar::CALENDAR_EVENTS,
            Oauth2::OPENID,
            Oauth2::USERINFO_EMAIL,
        ]);

        return $client;
    }
}
