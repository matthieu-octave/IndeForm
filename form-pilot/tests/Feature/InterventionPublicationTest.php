<?php

namespace Tests\Feature;

use App\Models\CalendarConflict;
use App\Models\CalendarConnection;
use App\Models\CalendarSyncRun;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\User;
use App\Services\CalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InterventionPublicationTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    /** @var array<string, array> Événements de l'agenda Google simulé, par identifiant. */
    private array $remote = [];

    /** @var list<string> Méthodes HTTP d'écriture reçues par l'agenda simulé. */
    private array $writes = [];

    private CalendarConnection $connection;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        config(['services.google_calendar.client_id' => 'test-client', 'services.google_calendar.client_secret' => 'test-secret']);
        $this->connection = CalendarConnection::forUser(auth()->id())->create([
            'provider' => 'google_calendar', 'calendar_id' => 'primary', 'account_key' => 'google-account',
            'access_token' => 'test-access', 'refresh_token' => 'test-refresh', 'token_expires_at' => now()->addHour(),
        ]);
        $this->client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5000]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-access'));
            $id = rawurldecode(substr(strtok($request->url(), '?'), strlen(self::EVENTS) + 1));

            return match ($request->method()) {
                'GET' => $id === '' || $id === false
                    ? Http::response(['items' => array_values($this->remote)])
                    : (isset($this->remote[$id]) ? Http::response($this->remote[$id]) : Http::response([], 404)),
                'POST' => $this->store($request),
                'DELETE' => $this->destroy($id),
            };
        });
    }

    public function test_publishing_from_the_card_sends_only_that_intervention(): void
    {
        $item = $this->intervention();
        $other = $this->intervention(['starts_at' => '14:00', 'ends_at' => '15:00']);

        $this->get(route('interventions.edit', $item))->assertOk()->assertSee('À publier')->assertSee('Publier dans l’agenda');
        $this->post(route('interventions.publish', $item))->assertSessionHas('success', 'Intervention publiée dans l’agenda.');

        $this->assertSame(['POST'], $this->writes);
        $this->assertSame('published', $item->refresh()->load('calendarConflict')->publication_state);
        $this->assertSame('to_publish', $other->refresh()->publication_state);
        $this->assertTrue(CalendarSyncRun::sole()->publishes);

        $item->update(['title' => 'Nouveau titre', 'calendar_dirty_at' => now()]);
        $this->get(route('interventions.edit', $item))->assertSee('Modification à publier')->assertSee('Publier la modification');
    }

    public function test_withdrawing_removes_the_event_but_keeps_the_intervention_out_of_bulk_publication(): void
    {
        $item = $this->intervention();
        $this->post(route('interventions.publish', $item));
        $eventId = $item->refresh()->calendar_event_id;

        $this->post(route('interventions.withdraw', $item))->assertSessionHas('success');

        $this->assertSame(['POST', 'DELETE'], $this->writes);
        $this->assertArrayNotHasKey($eventId, $this->remote);
        $item->refresh();
        $this->assertSame('confirmed', $item->status);
        $this->assertSame('excluded', $item->publication_state);
        $this->assertNull($item->calendar_event_id);

        $day = $this->day();
        $result = app(CalendarSyncService::class)->sync($this->connection, $day, $day, true);
        $this->assertSame(0, $result['pushed']);
        $this->assertSame(['POST', 'DELETE'], $this->writes);
        $this->assertSame('excluded', $item->refresh()->publication_state);

        $this->post(route('interventions.publish', $item))->assertSessionHas('success');
        $this->assertSame(['POST', 'DELETE', 'POST'], $this->writes);
        $this->assertSame('published', $item->refresh()->publication_state);
        $this->assertFalse($item->publish_excluded);
    }

    public function test_withdrawing_an_event_changed_in_the_calendar_opens_a_conflict_instead(): void
    {
        $item = $this->intervention();
        $this->post(route('interventions.publish', $item));
        $eventId = $item->refresh()->calendar_event_id;
        $this->remote[$eventId]['summary'] = 'Changé dans Google';
        $this->remote[$eventId]['etag'] = '"2"';

        $this->post(route('interventions.withdraw', $item))->assertSessionHas('error');

        $this->assertSame(['POST'], $this->writes);
        $this->assertArrayHasKey($eventId, $this->remote);
        $this->assertSame('changed', CalendarConflict::sole()->reason);
        $this->assertSame('conflict', $item->refresh()->publication_state);
        $this->post(route('interventions.publish', $item))->assertSessionHas('error');
        $this->assertSame(['POST'], $this->writes);
    }

    public function test_do_not_publish_excludes_a_local_intervention_from_bulk_publication(): void
    {
        $item = $this->intervention();
        $kept = $this->intervention(['starts_at' => '14:00', 'ends_at' => '15:00']);

        $this->post(route('interventions.withdraw', $item))->assertSessionHas('success');
        $this->assertSame('excluded', $item->refresh()->publication_state);

        $day = $this->day();
        $this->assertSame(1, app(CalendarSyncService::class)->sync($this->connection, $day, $day, true)['pushed']);
        $this->assertSame('published', $kept->refresh()->publication_state);
        $this->assertSame('excluded', $item->refresh()->publication_state);

        $this->get(route('connections'))->assertSee('0 à publier');
    }

    public function test_events_created_in_the_calendar_and_incomplete_interventions_are_never_sent(): void
    {
        $imported = $this->intervention(['source' => 'google_calendar', 'external_id' => 'x', 'calendar_key' => $this->connection->calendarKey(), 'calendar_event_id' => 'external']);
        $incomplete = $this->intervention(['group_name' => null]);

        $this->post(route('interventions.publish', $imported))->assertSessionHas('error');
        $this->post(route('interventions.withdraw', $imported))->assertSessionHas('error');
        $this->post(route('interventions.publish', $incomplete))->assertSessionHas('error');
        $this->assertSame('unpublishable', $incomplete->refresh()->publication_state);
        $this->get(route('connections'))->assertSee('1 incomplète');
        $this->assertSame([], $this->writes);
    }

    public function test_publication_actions_are_isolated_per_account(): void
    {
        $item = $this->intervention();
        $this->actingAs(User::factory()->create());

        $this->post(route('interventions.publish', $item))->assertNotFound();
        $this->post(route('interventions.withdraw', $item))->assertNotFound();
        $this->assertSame([], $this->writes);
    }

    /** Dans la période proposée par Connexions, quel que soit le jour d'exécution. */
    private function day(): Carbon
    {
        return now()->addDays(3)->startOfDay();
    }

    private function intervention(array $overrides = []): Intervention
    {
        return Intervention::forUser(auth()->id())->create([
            'client_id' => $this->client->id, 'title' => 'Architecture', 'group_name' => 'EADL',
            'scheduled_on' => $this->day()->toDateString(), 'starts_at' => '09:00', 'ends_at' => '10:00',
            'duration_minutes' => 60, 'status' => 'confirmed', 'is_billable' => true,
            'source' => 'manual', 'calendar_dirty_at' => now(), ...$overrides,
        ]);
    }

    private function store(Request $request)
    {
        $this->writes[] = 'POST';
        $event = [...$request->data(), 'status' => 'confirmed', 'etag' => '"1"'];
        $this->remote[$event['id']] = $event;

        return Http::response($event);
    }

    private function destroy(string $id)
    {
        $this->writes[] = 'DELETE';
        unset($this->remote[$id]);

        return Http::response(null, 204);
    }
}
