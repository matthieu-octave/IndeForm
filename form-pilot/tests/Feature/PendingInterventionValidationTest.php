<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendingInterventionValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_interventions_can_be_confirmed_from_the_dashboard(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create([
            'name' => 'MEWO',
            'hourly_rate_cents' => 5_000,
        ]);

        $intervention = Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id,
            'group_name' => 'EADL',
            'module_reference' => 'BC01-UA03',
            'title' => 'Architecture Hexagonale',
            'scheduled_on' => '2026-11-03',
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'duration_minutes' => 480,
            'status' => 'pending_validation',
            'is_billable' => true,
            'source' => 'google_calendar',
            'external_id' => 'event-123',
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('à valider', false)
            ->assertSee('MEWO - EADL - BC01-UA03 - Architecture Hexagonale');

        $this->post(route('interventions.validate-pending'), [
            'intervention_ids' => [$intervention->id],
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('interventions', [
            'id' => $intervention->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_agenda_displays_the_week_and_lets_the_user_start_from_a_time_slot(): void
    {
        $this->signIn();
        Client::forUser(auth()->id())->create([
            'name' => 'MEWO',
            'hourly_rate_cents' => 5_000,
        ]);

        $this->get(route('agenda.index', ['week' => '2026-11-03']))
            ->assertOk()
            ->assertSee('Agenda des interventions')
            ->assertSee('data-start="08:00"', false)
            ->assertSee('Planifier depuis l’agenda');
    }
}
