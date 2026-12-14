<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Recopie d'une base SQLite de production dans la base actuelle (MySQL en production après bascule). */
class TransferToMysqlTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().'/formpilot-source-'.uniqid().'.sqlite';
        touch($this->file);
        config(['database.connections.ancienne' => [
            'driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        Artisan::call('migrate', ['--database' => 'ancienne', '--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('ancienne');
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_it_copies_every_row_with_its_identifiers(): void
    {
        $this->seedSource();

        $this->artisan('formpilot:transferer-sqlite', ['source' => $this->file])
            ->expectsOutputToContain('Transfert terminé')
            ->assertSuccessful();

        $user = User::findOrFail(7);
        $this->assertSame('ancien@example.test', $user->email);
        $client = Client::withoutGlobalScopes()->findOrFail(12);
        $this->assertSame('MEWO', $client->name);
        $this->assertSame(7, $client->user_id);

        $intervention = Intervention::withoutGlobalScopes()->findOrFail(30);
        $this->assertSame('09:00', $intervention->starts_at);
        $this->assertSame('17:00', $intervention->ends_at);
        $this->assertSame(420, $intervention->duration_minutes);
        $this->assertTrue($intervention->is_billable);
        $this->assertSame('2026-11-17', $intervention->scheduled_on->toDateString());

        // Les identifiants suivants continuent après ceux recopiés.
        $next = Client::forUser(7)->create(['name' => 'Nouveau client']);
        $this->assertGreaterThan(12, $next->id);
    }

    public function test_simulation_writes_nothing(): void
    {
        $this->seedSource();

        $this->artisan('formpilot:transferer-sqlite', ['source' => $this->file, '--simulation' => true])
            ->expectsOutputToContain('rien n’a été écrit')
            ->assertSuccessful();

        $this->assertSame(0, User::count());
    }

    public function test_it_refuses_a_target_that_already_has_data(): void
    {
        $this->seedSource();
        User::factory()->create();

        $this->artisan('formpilot:transferer-sqlite', ['source' => $this->file])
            ->expectsOutputToContain('contient déjà des données')
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_it_refuses_a_source_with_other_migrations(): void
    {
        DB::connection('ancienne')->table('migrations')->orderByDesc('id')->limit(1)->delete();

        $this->artisan('formpilot:transferer-sqlite', ['source' => $this->file])
            ->expectsOutputToContain('Migrations différentes')
            ->assertFailed();
    }

    private function seedSource(): void
    {
        $db = DB::connection('ancienne');
        $now = '2026-11-30 10:00:00';
        $db->table('users')->insert([
            'id' => 7, 'name' => 'Ancien', 'email' => 'ancien@example.test', 'password' => bcrypt('motdepasse-long'),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('clients')->insert([
            'id' => 12, 'user_id' => 7, 'name' => 'MEWO', 'hourly_rate_cents' => 5_500, 'active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('interventions')->insert([
            'id' => 30, 'user_id' => 7, 'client_id' => 12, 'title' => 'Archi hexagonale',
            'scheduled_on' => '2026-11-17', 'starts_at' => '09:00', 'ends_at' => '17:00', 'duration_minutes' => 420,
            'status' => 'confirmed', 'is_billable' => 1, 'source' => 'manual',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
