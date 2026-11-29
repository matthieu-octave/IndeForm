<?php

namespace App\Services;

use App\Models\CalendarConnection;
use App\Models\Intervention;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CalendarProviderApi
{
    public function __construct(
        private readonly GoogleCalendarOAuthService $google,
        private readonly OutlookCalendarOAuthService $outlook,
    ) {}

    public function client(CalendarConnection $connection): PendingRequest
    {
        $token = $connection->provider === 'google_calendar'
            ? $this->google->authenticatedClient($connection)->getAccessToken()['access_token']
            : $this->outlook->accessToken($connection);

        $client = Http::acceptJson()->withToken($token)->withoutRedirecting()->connectTimeout(5)->timeout(15);

        if ($connection->provider === 'outlook_calendar') {
            $client->withHeaders(['Prefer' => 'outlook.timezone="UTC", IdType="ImmutableId"']);
        }

        return $client;
    }

    public function events(CalendarConnection $connection, PendingRequest $client, CarbonInterface $from, CarbonInterface $until): iterable
    {
        $base = $this->calendarUrl($connection);

        if ($connection->provider === 'google_calendar') {
            $pageToken = null;
            do {
                $filter = [
                    'timeMin' => $from->toRfc3339String(),
                    'timeMax' => $until->toRfc3339String(),
                    'singleEvents' => 'true',
                    'showDeleted' => 'true',
                    'fields' => 'nextPageToken,items(id,etag,summary,status,start,end,endTimeUnspecified,location,attendees(email))',
                    'maxResults' => 250,
                ];

                if ($pageToken !== null) {
                    $filter['pageToken'] = $pageToken;
                }

                $response = $this->expectSuccess($client->get($base.'/events', $filter));
                foreach ($response->json('items', []) as $event) {
                    yield $this->normalize($connection, $event);
                }
                $pageToken = $response->json('nextPageToken');
            } while ($pageToken);

            return;
        }

        $url = $base.'/calendarView';
        $filter = [
            'startDateTime' => $from->toRfc3339String(),
            'endDateTime' => $until->toRfc3339String(),
            '$select' => 'id,subject,start,end,location,isAllDay,isCancelled,changeKey,attendees,transactionId',
            '$top' => 200,
        ];

        do {
            if (! str_starts_with($url, 'https://graph.microsoft.com/v1.0/')) {
                throw new RuntimeException('Adresse de pagination Microsoft inattendue.');
            }

            $response = $this->expectSuccess($filter ? $client->get($url, $filter) : $client->get($url));
            foreach ($response->json('value', []) as $event) {
                yield $this->normalize($connection, $event);
            }
            $url = $response->json()['@odata.nextLink'] ?? null;
            $filter = [];
        } while ($url);
    }

    public function event(CalendarConnection $connection, PendingRequest $client, string $id): ?array
    {
        $response = $client->get($this->eventUrl($connection, $id));

        if (in_array($response->status(), [404, 410], true)) {
            return null;
        }

        return $this->normalize($connection, $this->expectSuccess($response)->json());
    }

    public function publish(CalendarConnection $connection, PendingRequest $client, Intervention $intervention, ?array $remote): array
    {
        $isGoogle = $connection->provider === 'google_calendar';
        $zone = config('app.timezone');
        $day = $intervention->scheduled_on->toDateString();
        $start = Carbon::parse($day.' '.$intervention->starts_at, $zone);
        $end = Carbon::parse($day.' '.$intervention->ends_at, $zone);

        $event = $isGoogle ? [
            'summary' => $intervention->calendar_label,
            'location' => $intervention->location ?? '',
            'start' => ['dateTime' => $start->toRfc3339String(), 'timeZone' => $zone],
            'end' => ['dateTime' => $end->toRfc3339String(), 'timeZone' => $zone],
        ] : [
            'subject' => $intervention->calendar_label,
            'location' => ['displayName' => $intervention->location ?? ''],
            'start' => ['dateTime' => $start->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $end->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
        ];

        if ($remote) {
            $response = (clone $client)->withHeaders(array_filter(['If-Match' => $remote['etag']]))
                ->patch($this->eventUrl($connection, $remote['id']), $event);
        } else {
            $event += $isGoogle
                ? ['id' => str_replace('-', '', $intervention->calendar_publish_id)]
                : ['transactionId' => $intervention->calendar_publish_id];
            $response = $client->post($this->calendarUrl($connection).'/events', $event);

            if ($isGoogle && $response->status() === 409) {
                return $this->event($connection, $client, $event['id'])
                    ?? throw new RuntimeException('Google n’a pas renvoyé l’événement existant.');
            }
        }

        return $this->normalize($connection, $this->expectSuccess($response)->json());
    }

    public function delete(CalendarConnection $connection, PendingRequest $client, array $remote): void
    {
        $response = (clone $client)->withHeaders(array_filter(['If-Match' => $remote['etag']]))
            ->delete($this->eventUrl($connection, $remote['id']));

        if (! in_array($response->status(), [404, 410], true)) {
            $this->expectSuccess($response);
        }
    }

    private function calendarUrl(CalendarConnection $connection): string
    {
        $id = rawurlencode($connection->calendar_id);

        return match ($connection->provider) {
            'google_calendar' => 'https://www.googleapis.com/calendar/v3/calendars/'.$id,
            'outlook_calendar' => 'https://graph.microsoft.com/v1.0/me/'.($id === 'primary' ? 'calendar' : 'calendars/'.$id),
        };
    }

    private function eventUrl(CalendarConnection $connection, string $id): string
    {
        return $this->calendarUrl($connection).'/events/'.rawurlencode($id);
    }

    private function expectSuccess(Response $response): Response
    {
        $response->throw();

        if (! $response->successful()) {
            throw new RuntimeException('Réponse inattendue du fournisseur de calendrier.');
        }

        return $response;
    }

    private function normalize(CalendarConnection $connection, array $event): array
    {
        $isGoogle = $connection->provider === 'google_calendar';
        $start = $event['start']['dateTime'] ?? null;
        $end = $event['end']['dateTime'] ?? null;

        if (! $isGoogle) {
            // Microsoft Graph renvoie les horaires en UTC grâce à l’en-tête Prefer.
            $start = $start ? rtrim($start, 'Z').'Z' : null;
            $end = $end ? rtrim($end, 'Z').'Z' : null;
        }

        $etag = $event[$isGoogle ? 'etag' : '@odata.etag'] ?? null;
        $normalized = [
            'id' => $event['id'] ?? null,
            'etag' => $etag,
            'title' => $event[$isGoogle ? 'summary' : 'subject'] ?? null,
            'starts_at' => $start,
            'ends_at' => $end,
            'location' => $isGoogle ? ($event['location'] ?? null) : ($event['location']['displayName'] ?? null),
            'cancelled' => $isGoogle ? ($event['status'] ?? null) === 'cancelled' : ($event['isCancelled'] ?? false),
            'all_day' => $isGoogle ? (! $start || ! $end || ($event['endTimeUnspecified'] ?? false)) : ($event['isAllDay'] ?? false),
            'has_attendees' => ! empty($event['attendees']),
            'publish_id' => $isGoogle ? ($event['id'] ?? null) : ($event['transactionId'] ?? null),
        ];
        $normalized['version'] = $event['changeKey'] ?? $etag ?? hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));

        return $normalized;
    }
}
