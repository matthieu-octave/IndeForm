<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SyncEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Tâches planifiées déclenchées par HTTP (copie Vercel). */
class PlanificateurTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_is_hidden_without_secret(): void
    {
        config(['compte.planificateur.secret' => null]);

        $this->postJson('/_planificateur/compte/quotidien', [], ['Authorization' => 'Bearer '])->assertNotFound();
    }

    public function test_wrong_secret_is_refused(): void
    {
        config(['compte.planificateur.secret' => 'un-secret-de-test-assez-long']);

        $this->postJson('/_planificateur/compte/quotidien')->assertUnauthorized();
        $this->postJson('/_planificateur/compte/quotidien', [], ['Authorization' => 'Bearer autre'])->assertUnauthorized();
    }

    public function test_unknown_task_is_not_found(): void
    {
        config(['compte.planificateur.secret' => 'un-secret-de-test-assez-long']);

        $this->postJson('/_planificateur/compte/inconnue', [], ['Authorization' => 'Bearer un-secret-de-test-assez-long'])->assertNotFound();
    }

    public function test_daily_task_runs_its_commands(): void
    {
        config(['compte.planificateur.secret' => 'un-secret-de-test-assez-long']);
        Artisan::spy();

        $this->postJson('/_planificateur/compte/quotidien', [], ['Authorization' => 'Bearer un-secret-de-test-assez-long'])
            ->assertOk()
            ->assertJson(['tache' => 'quotidien', 'resultats' => ['compte:purger-journaux' => 0, 'compte:expirer-acces' => 0]]);

        Artisan::shouldHaveReceived('call')->with('compte:purger-journaux');
        Artisan::shouldHaveReceived('call')->with('compte:expirer-acces');
    }

    public function test_daily_commands_succeed_and_leave_no_expired_entries(): void
    {
        $this->assertSame(0, Artisan::call('compte:purger-journaux'));
        $this->assertSame(0, Artisan::call('compte:expirer-acces'));
        $this->assertSame(0, SyncEvent::where('created_at', '<', now()->subDays(SyncEvent::RETENTION_DAYS))->count());
        $this->assertSame(0, AuditLog::where('created_at', '<', now()->subYear())->count());
    }
}
