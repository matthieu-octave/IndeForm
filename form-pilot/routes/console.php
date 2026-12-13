<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('formpilot:importer-agendas')->hourly()->withoutOverlapping(60);
// Sauvegarde propre à SQLite (VACUUM INTO). Sur MySQL ou PostgreSQL (Supabase), l'hébergeur de la base s'en charge.
Schedule::command('formpilot:sauvegarder')->dailyAt(config('formpilot.backup.time'))->withoutOverlapping(30)
    ->when(fn () => DB::connection()->getDriverName() === 'sqlite');
Schedule::command('formpilot:lire-journal-compte')->hourly()->withoutOverlapping(30);
