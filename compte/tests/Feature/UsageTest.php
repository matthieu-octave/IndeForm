<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Usage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Taille de la base affichée dans la console d'administration. */
class UsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_size_is_measured_on_a_database_server(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            $this->markTestSkipped('Mesure faite par le serveur de base de données (MySQL, MariaDB ou PostgreSQL).');
        }

        User::factory()->create();

        $this->assertGreaterThan(0, Usage::databaseBytes());
    }
}
