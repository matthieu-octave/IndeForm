<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Tâches planifiées déclenchées par HTTP (copie Vercel). */
class PlanificateurTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_is_hidden_without_secret(): void
    {
        config(['formpilot.planificateur.secret' => null]);

        $this->postJson('/_planificateur/pilot/horaire')->assertNotFound();
    }

    public function test_wrong_secret_is_refused(): void
    {
        config(['formpilot.planificateur.secret' => 'un-secret-de-test-assez-long']);

        $this->postJson('/_planificateur/pilot/horaire', [], ['Authorization' => 'Bearer autre'])->assertUnauthorized();
    }

    public function test_hourly_task_runs_calendar_import_and_compte_journal(): void
    {
        config(['formpilot.planificateur.secret' => 'un-secret-de-test-assez-long']);

        $this->postJson('/_planificateur/pilot/horaire', [], ['Authorization' => 'Bearer un-secret-de-test-assez-long'])
            ->assertOk()
            ->assertJson(['resultats' => ['formpilot:importer-agendas' => 0, 'formpilot:lire-journal-compte' => 0]]);
    }

    public function test_a_failing_command_is_reported_as_an_error(): void
    {
        config(['formpilot.planificateur.secret' => 'un-secret-de-test-assez-long']);
        Artisan::command('formpilot:echec', fn () => 1);
        config(['formpilot.planificateur.taches' => ['horaire' => ['formpilot:echec']]]);

        $this->postJson('/_planificateur/pilot/horaire', [], ['Authorization' => 'Bearer un-secret-de-test-assez-long'])
            ->assertStatus(500)
            ->assertJson(['resultats' => ['formpilot:echec' => 1]]);
    }
}
