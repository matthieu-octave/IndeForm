<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Sauvegarde de la base et pages légales. */
class BetaReadinessTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/formpilot-sauvegardes-'.uniqid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_backup_writes_a_readable_compressed_copy_and_rotates(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('La sauvegarde VACUUM INTO ne concerne que SQLite.');
        }

        // Base sur fichier, hors transaction de test : VACUUM INTO ne s’exécute pas dans une transaction.
        File::ensureDirectoryExists($this->dir);
        DB::connection()->rollBack();
        config(['database.connections.sqlite.database' => $this->dir.'/source.sqlite']);
        touch($this->dir.'/source.sqlite');
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);

        $user = User::factory()->create();
        Client::forUser($user->id)->create(['name' => 'Organisme sauvegardé']);

        File::ensureDirectoryExists($this->dir);
        $old = $this->dir.'/formpilot-2026-01-01_030000.sqlite.gz';
        file_put_contents($old, 'ancienne');
        touch($old, now()->subDays(20)->getTimestamp());
        $recent = $this->dir.'/formpilot-2026-11-28_030000.sqlite.gz';
        file_put_contents($recent, 'récente');
        touch($recent, now()->subDays(2)->getTimestamp());

        $this->artisan('formpilot:sauvegarder', ['--dossier' => $this->dir, '--jours' => 14])->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);
        $files = array_values(array_diff(glob($this->dir.'/formpilot-*.sqlite.gz'), [$recent]));
        $this->assertCount(1, $files);
        $this->assertSame([], glob($this->dir.'/formpilot-*.sqlite'), 'aucune copie non compressée ne reste');
        $this->assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4));

        // La copie se restaure et contient les données.
        $restored = $this->dir.'/restauree.sqlite';
        file_put_contents($restored, gzdecode(file_get_contents($files[0])));
        $pdo = new \PDO('sqlite:'.$restored);
        $this->assertSame('Organisme sauvegardé', $pdo->query('select name from clients')->fetchColumn());
    }

    public function test_backup_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('formpilot:sauvegarder')->assertSuccessful();
    }

    public function test_legal_pages_are_public_and_linked(): void
    {
        $this->get(route('legal.privacy'))->assertOk()
            ->assertSee('Politique de confidentialité')
            ->assertSee('calendar.events')
            ->assertSee('Limited Use');
        $this->get(route('legal.notice'))->assertOk()->assertSee('SIRET');

        $this->get(route('login'))->assertOk()->assertSee(route('legal.privacy'));
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee(route('legal.privacy'));
    }

    public function test_backup_is_only_scheduled_on_sqlite(): void
    {
        $sauvegarde = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'formpilot:sauvegarder'));

        $this->assertNotNull($sauvegarde);
        $this->assertSame(DB::connection()->getDriverName() === 'sqlite', $sauvegarde->filtersPass($this->app));
    }
}
