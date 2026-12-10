<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Services\CalendarImportService;
use App\Services\InvoiceDraftService;
use App\Services\WorkDuration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LunchBreakTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_full_day_loses_the_lunch_break_but_half_days_do_not(): void
    {
        $this->signIn();
        $duration = app(WorkDuration::class);

        $this->assertSame(420, $duration->minutes(auth()->id(), '09:00', '17:00'));
        $this->assertSame(240, $duration->minutes(auth()->id(), '09:00', '13:00'));
        $this->assertSame(240, $duration->minutes(auth()->id(), '13:00', '17:00'));
        $this->assertSame(180, $duration->minutes(auth()->id(), '12:00', '15:00'));
        $this->assertSame(210, $duration->minutes(auth()->id(), '09:00', '12:30'));
    }

    public function test_the_lunch_break_follows_the_business_profile_and_can_be_disabled(): void
    {
        $this->signIn();

        $this->put(route('business.update'), ['name' => 'Octave', 'lunch_break_start' => '12:30', 'lunch_break_end' => '14:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame(390, app(WorkDuration::class)->minutes(auth()->id(), '09:00', '17:00'));

        $this->put(route('business.update'), ['name' => 'Octave', 'lunch_break_start' => '', 'lunch_break_end' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(480, app(WorkDuration::class)->minutes(auth()->id(), '09:00', '17:00'));

        $this->put(route('business.update'), ['name' => 'Octave', 'lunch_break_start' => '13:00', 'lunch_break_end' => '12:00'])
            ->assertSessionHasErrors('lunch_break_end');
    }

    public function test_calendar_import_counts_seven_hours_for_a_nine_to_five_day(): void
    {
        $this->signIn();
        $this->client();

        $intervention = app(CalendarImportService::class)->import('google_calendar', [
            'external_id' => 'day-1',
            'title' => 'MEWO - EADL - BC01-UA03 - Archi hexagonale',
            'starts_at' => '2026-11-17 09:00:00',
            'ends_at' => '2026-11-17 17:00:00',
        ], auth()->id());

        $this->assertSame(420, $intervention->duration_minutes);
    }

    public function test_a_resync_fixes_only_the_duration_without_asking_for_validation_again(): void
    {
        $this->signIn();
        $client = $this->client();
        $intervention = $this->intervention($client, 'day-2');

        app(CalendarImportService::class)->import('google_calendar', [
            'external_id' => 'day-2',
            'title' => 'MEWO - EADL - BC01-UA03 - Archi hexagonale',
            'starts_at' => '2026-11-17 09:00:00',
            'ends_at' => '2026-11-17 17:00:00',
        ], auth()->id());

        $intervention->refresh();
        $this->assertSame(420, $intervention->duration_minutes);
        $this->assertSame('confirmed', $intervention->status);
    }

    public function test_the_command_previews_then_fixes_draft_invoices_only(): void
    {
        $this->signIn();
        $client = $this->client();
        $draftDay = $this->intervention($client, 'day-3');
        $draft = app(InvoiceDraftService::class)->createForMonth('2026-11', auth()->id())->first();
        $this->assertSame(44_000, $draft->total_cents);

        $issuedDay = $this->intervention($client, 'day-4', '2026-10-15');
        $issued = app(InvoiceDraftService::class)->createForMonth('2026-10', auth()->id())->first();
        $issued->update(['status' => 'issued']);

        $this->artisan('formpilot:pause-meridienne')->assertSuccessful();
        $this->assertSame(480, $draftDay->fresh()->duration_minutes);

        $this->artisan('formpilot:pause-meridienne', ['--appliquer' => true])->assertSuccessful();

        $this->assertSame(420, $draftDay->fresh()->duration_minutes);
        $this->assertSame('confirmed', $draftDay->fresh()->status);
        $this->assertSame(420, $draft->lines()->first()->quantity_minutes);
        $this->assertSame(38_500, $draft->fresh()->total_cents);

        $this->assertSame(480, $issuedDay->fresh()->duration_minutes);
        $this->assertSame(44_000, $issued->fresh()->total_cents);
    }

    public function test_a_client_can_have_its_own_lunch_break(): void
    {
        $this->signIn();
        $mewo = $this->client();
        $other = Client::forUser(auth()->id())->create(['name' => 'BPC', 'hourly_rate_cents' => 5_000]);
        $duration = app(WorkDuration::class);

        $mewo->update(['lunch_break_start' => '12:30', 'lunch_break_end' => '14:00']);

        $this->assertSame(390, $duration->minutes(auth()->id(), '09:00', '17:00', $mewo->id));
        $this->assertSame(420, $duration->minutes(auth()->id(), '09:00', '17:00', $other->id));
        // 9h-13h englobait 12h-13h mais pas 12h30-14h : la matinée reste entière chez ce client.
        $this->assertSame(240, $duration->minutes(auth()->id(), '09:00', '13:00', $mewo->id));
        $this->assertSame(['12:30', '14:00'], $duration->breakFor(auth()->id(), $mewo->id));
        $this->assertSame(['12:00', '13:00'], $duration->breakFor(auth()->id(), $other->id));
    }

    public function test_saving_a_client_lunch_break_recalculates_its_interventions_and_the_agenda(): void
    {
        $this->signIn();
        $client = $this->client();
        $day = $this->intervention($client, 'day-5', '2026-12-09');
        $day->update(['duration_minutes' => 420]);
        $issuedDay = $this->intervention($client, 'day-6', '2026-10-15');
        app(InvoiceDraftService::class)->createForMonth('2026-10', auth()->id())->first()->update(['status' => 'issued']);

        $this->put(route('clients.update', $client), [
            'name' => 'MEWO', 'calendar_name' => 'MEWO', 'hourly_rate' => '55', 'active' => '1',
            'lunch_break_start' => '12:30', 'lunch_break_end' => '14:00',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('12:30', $client->fresh()->lunch_break_start);
        $this->assertSame(390, $day->fresh()->duration_minutes);
        $this->assertSame(480, $issuedDay->fresh()->duration_minutes);

        $this->get(route('agenda.index', ['week' => '2026-12-09']))
            ->assertSee('--pause-offset: 210; --pause-span: 90;', false)
            ->assertSee('6,5 h');

        $this->put(route('clients.update', $client), [
            'name' => 'MEWO', 'hourly_rate' => '55', 'lunch_break_start' => '14:00', 'lunch_break_end' => '13:00',
        ])->assertSessionHasErrors('lunch_break_end');
    }

    private function client(): Client
    {
        return Client::forUser(auth()->id())->create([
            'name' => 'MEWO',
            'calendar_name' => 'MEWO',
            'hourly_rate_cents' => 5_500,
            'active' => true,
        ]);
    }

    private function intervention(Client $client, string $externalId, string $date = '2026-11-17'): Intervention
    {
        return Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id,
            'group_name' => 'EADL',
            'module_reference' => 'BC01-UA03',
            'title' => 'Archi hexagonale',
            'scheduled_on' => $date,
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'duration_minutes' => 480,
            'status' => 'confirmed',
            'is_billable' => true,
            'source' => 'google_calendar',
            'external_id' => $externalId,
        ]);
    }
}
