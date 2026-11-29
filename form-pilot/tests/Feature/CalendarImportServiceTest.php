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
}
