<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Services\CalendarImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_timed_google_event_with_pending_validation_status(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create([
            'name' => 'MEWO Formation',
            'calendar_name' => 'MEWO',
            'module_reference_required' => true,
            'hourly_rate_cents' => 5_000,
        ]);

        $intervention = app(CalendarImportService::class)->import('google_calendar', [
            'external_id' => 'google-event-42',
            'title' => 'MEWO - EADL - BC01-UA03 - Architecture Hexagonale',
            'starts_at' => '2026-11-03 09:00:00',
            'ends_at' => '2026-11-03 12:30:00',
            'location' => 'Metz',
        ], auth()->id());

        $this->assertNotNull($intervention);
        $this->assertSame($client->id, $intervention->client_id);
        $this->assertSame('pending_validation', $intervention->status);
        $this->assertSame(210, $intervention->duration_minutes);
        $this->assertSame('MEWO - EADL - BC01-UA03 - Architecture Hexagonale', $intervention->load('client')->calendar_label);
    }

    public function test_an_event_changed_after_validation_is_presented_again_for_validation(): void
    {
        $this->signIn();
        Client::forUser(auth()->id())->create([
            'name' => 'MEWO',
            'module_reference_required' => false,
            'hourly_rate_cents' => 5_000,
        ]);

        $service = app(CalendarImportService::class);
        $event = [
            'external_id' => 'google-event-43',
            'title' => 'MEWO - EADL - Architecture Hexagonale',
            'starts_at' => '2026-11-03 09:00:00',
            'ends_at' => '2026-11-03 12:00:00',
        ];

        $intervention = $service->import('google_calendar', $event, auth()->id());
        $intervention->update(['status' => 'confirmed']);

        $updated = $service->import('google_calendar', [
            ...$event,
            'ends_at' => '2026-11-03 13:00:00',
        ], auth()->id());

        $this->assertSame($intervention->id, $updated->id);
        $this->assertSame('pending_validation', $updated->status);
        $this->assertSame(240, $updated->duration_minutes);
    }

    public function test_it_ignores_all_day_events_and_unrecognized_titles(): void
    {
        $this->signIn();
        Client::forUser(auth()->id())->create([
            'name' => 'MEWO',
            'hourly_rate_cents' => 5_000,
        ]);

        $service = app(CalendarImportService::class);

        $this->assertNull($service->import('google_calendar', [
            'external_id' => 'google-event-all-day',
            'title' => 'MEWO - EADL - Architecture Hexagonale',
            'starts_at' => '2026-11-03 00:00:00',
            'ends_at' => '2026-11-04 00:00:00',
            'all_day' => true,
        ], auth()->id()));

        $this->assertNull($service->import('outlook_calendar', [
            'external_id' => 'outlook-event-unmatched',
            'title' => 'Réunion interne',
            'starts_at' => '2026-11-03 09:00:00',
            'ends_at' => '2026-11-03 10:00:00',
        ], auth()->id()));

        $this->assertDatabaseCount('interventions', 0);
    }

    public function test_short_titles_are_imported_to_be_completed_before_confirmation(): void
    {
        $this->signIn();
        $mewo = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'module_reference_required' => true, 'hourly_rate_cents' => 5_000]);
        Client::forUser(auth()->id())->create(['name' => 'BPC-ESC', 'calendar_name' => 'BPC', 'hourly_rate_cents' => 5_000]);
        $service = app(CalendarImportService::class);
        $event = fn (string $id, string $title, string $end = '12:00') => [
            'external_id' => $id, 'title' => $title, 'starts_at' => '2026-12-04 09:00:00', 'ends_at' => "2026-12-04 {$end}:00",
        ];

        $bpc = $service->import('google_calendar', $event('bpc', 'BPC - ESTD Fil Rouge'), auth()->id());
        $this->assertSame(['ESTD', null, 'Fil Rouge'], [$bpc->group_name, $bpc->module_reference, $bpc->title]);
        $this->assertTrue($bpc->load('client')->isComplete());

        $bare = $service->import('google_calendar', $event('mewo', 'MEWO'), auth()->id());
        $this->assertSame([$mewo->id, null, 'Formation', 'pending_validation'], [$bare->client_id, $bare->group_name, $bare->title, $bare->status]);
        $this->assertFalse($bare->load('client')->isComplete());

        $noReference = $service->import('google_calendar', $event('ref', 'MEWO - CDWFS - Framework FE'), auth()->id());
        $this->assertSame(['CDWFS', null, 'Framework FE'], [$noReference->group_name, $noReference->module_reference, $noReference->title]);
        $this->assertFalse($noReference->load('client')->isComplete());

        foreach (['Communication BPC-ESC Rentrée 2026', 'Webinaire – Plateformes MEWO (SC FORM, Teams)', 'RV Hugo', 'BPC - '] as $i => $title) {
            $this->assertNull($service->import('google_calendar', $event("other-{$i}", $title), auth()->id()), $title);
        }

        // Ce qui a été complété dans Form'Pilot survit à une modification de l'horaire dans l'agenda.
        $bare->update(['group_name' => 'CDWFS', 'module_reference' => 'BC02', 'title' => 'Framework FE', 'status' => 'confirmed']);
        $moved = $service->import('google_calendar', $event('mewo', 'MEWO', '13:00'), auth()->id());
        $this->assertSame(['CDWFS', 'BC02', 'Framework FE', 240, 'pending_validation'],
            [$moved->group_name, $moved->module_reference, $moved->title, $moved->duration_minutes, $moved->status]);
    }
}
