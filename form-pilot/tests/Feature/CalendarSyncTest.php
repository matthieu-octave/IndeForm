<?php

namespace Tests\Feature;

use App\Models\CalendarConflict;
use App\Models\CalendarConnection;
use App\Models\CalendarSyncRun;
use App\Models\Client;
use App\Models\Intervention;
use App\Services\CalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_outlook_callback_and_paginated_import_are_read_only(): void
    {
        $this->signIn();
        config([
            'services.outlook_calendar.client_id' => 'test-client',
            'services.outlook_calendar.client_secret' => 'test-secret',
            'services.outlook_calendar.redirect_uri' => 'http://localhost:8000/connexions/outlook/callback',
        ]);

        Http::preventStrayRequests();
        $page = 'https://graph.microsoft.com/v1.0/me/calendar/calendarView?$skiptoken=second';
        Http::fake(function (Request $request) use ($page) {
            if (str_starts_with($request->url(), 'https://login.microsoftonline.com/')) {
                $this->assertSame(session('test-verifier'), $request['code_verifier']);

                return Http::response(['access_token' => 'outlook-access', 'refresh_token' => 'outlook-refresh', 'expires_in' => 3600]);
            }

            if (str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/me?')) {
                return Http::response(['id' => 'outlook-account', 'mail' => 'calendrier@example.test']);
            }

            $this->assertSame('GET', $request->method());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer outlook-access'));
            if ($request->url() === $page) {
                return Http::response(['value' => [[
                    'id' => 'r1', 'changeKey' => 'v1', 'subject' => 'MEWO - EADL - BC01-UA03 Architecture Hexagonale',
                    'start' => ['dateTime' => '2026-11-03T08:00:00.0000000'],
                    'end' => ['dateTime' => '2026-11-03T09:15:00.0000000'],
                ]]]);
            }

            $this->assertStringContainsString('calendarView', $request->url());

            return Http::response(['value' => [], '@odata.nextLink' => $page]);
        });

        Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5000, 'module_reference_required' => true]);
        $this->get(route('connections.outlook.redirect'))->assertRedirectContains('code_challenge_method=S256');
        $state = session('outlook_oauth_state');
        session(['test-verifier' => session('outlook_oauth_verifier')]);
        $this->get(route('connections.outlook.callback', ['code' => 'test-code', 'state' => $state]))->assertSessionHas('success');
        $connection = CalendarConnection::sole();
        $this->assertSame('calendrier@example.test', $connection->email);
        $this->assertNotSame('outlook-refresh', $connection->getRawOriginal('refresh_token'));

        $this->post(route('connections.outlook.sync'), ['from' => '2026-11-03', 'to' => '2026-11-03'])
            ->assertSessionHas('success');
        $summary = CalendarSyncRun::sole()->summary;
        $this->assertSame(1, $summary['pulled'], json_encode($summary));
        $import = Intervention::sole();
        $this->assertSame('BC01-UA03', $import->module_reference);
        $this->assertSame('09:00', $import->starts_at);
        $this->assertSame(75, $import->duration_minutes);
        $this->assertSame('pending_validation', $import->status);
        Http::assertSentCount(4);
    }

    public function test_google_publication_is_idempotent_and_an_external_change_opens_a_conflict(): void
    {
        $this->signIn();
        config(['services.google_calendar.client_id' => 'test-client', 'services.google_calendar.client_secret' => 'test-secret']);
        $connection = CalendarConnection::forUser(auth()->id())->create([
            'provider' => 'google_calendar', 'calendar_id' => 'primary', 'account_key' => 'google-account',
            'access_token' => 'test-access', 'refresh_token' => 'test-refresh', 'token_expires_at' => now()->addHour(),
        ]);
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5000]);
        $item = Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id, 'title' => 'Architecture', 'group_name' => 'EADL',
            'scheduled_on' => '2026-11-03', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'duration_minutes' => 60, 'status' => 'confirmed', 'calendar_dirty_at' => now(),
        ]);

        $remote = null;
        $posts = 0;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$remote, &$posts) {
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-access'));
            if ($request->method() === 'POST') {
                $posts++;
                $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $request['id']);
                $remote = [...$request->data(), 'status' => 'confirmed', 'etag' => '"1"'];

                // The provider created the event, but the first response was lost.
                return Http::response([], 503);
            }

            $this->assertSame('GET', $request->method());

            return Http::response(['items' => $remote ? [$remote] : []]);
        });

        $service = app(CalendarSyncService::class);
        $day = Carbon::parse('2026-11-03');
        $this->assertSame(0, $service->sync($connection, $day, $day)['pushed']);
        $this->assertSame(1, $service->sync($connection, $day, $day, true)['errors']);
        $this->assertSame(0, $service->sync($connection, $day, $day, true)['pushed']);
        $this->assertSame(1, $posts);
        $this->assertDatabaseCount('interventions', 1);
        $this->assertTrue($item->refresh()->calendar_owned);

        $item->refresh()->update(['title' => 'Modification locale', 'calendar_dirty_at' => now()]);
        $remote['summary'] = 'MEWO - EADL - Modification distante';
        $remote['etag'] = '"2"';
        $this->assertSame(1, $service->sync($connection, $day, $day, true)['conflicts']);
        $this->assertSame(0, Intervention::billable()->count());
        $this->assertSame('Modification locale', $item->refresh()->title);
        $service->resolve(CalendarConflict::sole(), 'calendar');
        $this->assertSame('Modification distante', $item->refresh()->title);
        $this->assertSame('pending_validation', $item->status);
    }

    public function test_outlook_publication_only_sends_events_created_by_formpilot(): void
    {
        $this->signIn();
        config(['services.outlook_calendar.client_id' => 'test-client', 'services.outlook_calendar.client_secret' => 'test-secret']);
        $connection = CalendarConnection::forUser(auth()->id())->create([
            'provider' => 'outlook_calendar', 'calendar_id' => 'primary', 'account_key' => 'outlook-account',
            'access_token' => 'test-access', 'refresh_token' => 'test-refresh', 'token_expires_at' => now()->addHour(),
        ]);
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5000]);
        $local = Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id, 'title' => 'Architecture', 'group_name' => 'EADL',
            'scheduled_on' => '2026-11-30', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'duration_minutes' => 60, 'status' => 'planned',
        ]);

        $foreign = [
            'id' => 'external', 'changeKey' => 'v1', 'subject' => 'MEWO - EADL - Bases du web',
            'start' => ['dateTime' => '2026-11-30T08:00:00'], 'end' => ['dateTime' => '2026-11-30T09:00:00'],
        ];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($foreign) {
            if ($request->method() === 'GET') {
                return Http::response(['value' => [$foreign]]);
            }
            $this->assertSame('POST', $request->method());
            $this->assertSame('https://graph.microsoft.com/v1.0/me/calendar/events', $request->url());
            $this->assertSame('2026-11-30T08:00:00', $request['start']['dateTime']);
            $this->assertNotEmpty($request['transactionId']);
            $this->assertArrayNotHasKey('attendees', $request->data());

            return Http::response([...$request->data(), 'id' => 'local-remote', 'changeKey' => 'v1'], 201);
        });

        $day = Carbon::parse('2026-11-30');
        $service = app(CalendarSyncService::class);
        $service->sync($connection, $day, $day);
        Intervention::where('calendar_event_id', 'external')->firstOrFail()->update(['title' => 'Correction locale', 'calendar_dirty_at' => now()]);
        $result = $service->sync($connection, $day, $day, true);
        $this->assertSame(1, $result['pushed']);
        $this->assertSame('local-remote', $local->refresh()->calendar_event_id);
        $this->assertDatabaseHas('interventions', ['calendar_event_id' => 'external', 'calendar_owned' => false, 'title' => 'Correction locale']);
        Http::assertSentCount(3);
    }
}
