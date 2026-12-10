<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('formpilot:importer-agendas')->hourly()->withoutOverlapping(60);
Schedule::command('formpilot:sauvegarder')->dailyAt(config('formpilot.backup.time'))->withoutOverlapping(30);
Schedule::command('formpilot:lire-journal-compte')->hourly()->withoutOverlapping(30);
