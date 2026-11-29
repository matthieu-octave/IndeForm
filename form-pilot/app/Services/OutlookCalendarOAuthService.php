<?php

namespace App\Services;

use App\Models\CalendarConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OutlookCalendarOAuthService
{
    private const SCOPE = 'offline_access https://graph.microsoft.com/User.Read https://graph.microsoft.com/Calendars.ReadWrite';

    public function isConfigured(): bool
    {
        return filled(config('services.outlook_calendar.client_id'))
            && filled(config('services.outlook_calendar.client_secret'))
            && filled(config('services.outlook_calendar.redirect_uri'));
    }

    public function authorizationUrl(string $state, string $verifier): string
    {
        return $this->endpoint('authorize').'?'.http_build_query([
            'client_id' => config('services.outlook_calendar.client_id'),
            'response_type' => 'code',
            'redirect_uri' => config('services.outlook_calendar.redirect_uri'),
            'scope' => self::SCOPE,
            'state' => $state,
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function connect(string $code, string $verifier, int $userId): CalendarConnection
    {
        $tokens = $this->tokens([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => config('services.outlook_calendar.redirect_uri'),
        ]);

        $identity = Http::withToken($tokens['access_token'])->acceptJson()->withoutRedirecting()->timeout(15)
            ->get('https://graph.microsoft.com/v1.0/me', ['$select' => 'id,mail,userPrincipalName']);

        if (! $identity->successful() || blank($identity->json('id')) || blank($tokens['refresh_token'] ?? null)) {
            throw new RuntimeException('Microsoft n’a pas fourni une identité ou un accès renouvelable.');
        }

        $account = $identity->json('id');
        $calendarId = config('services.outlook_calendar.calendar_id', 'primary');
        $previous = CalendarConnection::forUser($userId)->where('provider', 'outlook_calendar')->first();
        $sameCalendar = $previous?->account_key === $account && $previous?->calendar_id === $calendarId;

        return CalendarConnection::forUser($userId)->updateOrCreate(['provider' => 'outlook_calendar'], [
            'email' => $identity->json('mail') ?: $identity->json('userPrincipalName'),
            'account_key' => $account,
            'calendar_id' => $calendarId,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'token_expires_at' => now()->addSeconds((int) $tokens['expires_in']),
            'last_synced_at' => $sameCalendar ? $previous->last_synced_at : null,
            'auto_import' => $sameCalendar && $previous->auto_import,
        ]);
    }

    public function accessToken(CalendarConnection $connection): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Les identifiants Microsoft ne sont pas configurés.');
        }

        if ($connection->token_expires_at?->isAfter(now()->addMinute())) {
            return $connection->access_token;
        }

        $tokens = $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
        $connection->update([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $connection->refresh_token,
            'token_expires_at' => now()->addSeconds((int) $tokens['expires_in']),
        ]);

        return $connection->access_token;
    }

    private function tokens(array $parameters): array
    {
        $response = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(15)->post($this->endpoint('token'), [
            ...$parameters,
            'client_id' => config('services.outlook_calendar.client_id'),
            'client_secret' => config('services.outlook_calendar.client_secret'),
            'scope' => self::SCOPE,
        ]);

        if (! $response->successful() || blank($response->json('access_token')) || (int) $response->json('expires_in') <= 0) {
            throw new RuntimeException('Microsoft a refusé le jeton. Vérifiez la configuration ou reconnectez Outlook.');
        }

        return $response->json();
    }

    private function endpoint(string $action): string
    {
        $tenant = rawurlencode(config('services.outlook_calendar.tenant', 'common'));

        return "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/{$action}";
    }
}
