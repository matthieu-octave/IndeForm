<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\Usage;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Vue d'ensemble : comptes, activité et ressources du serveur. */
class ResourceUsage extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $total = User::count();
        $active = User::where('last_login_at', '>=', now()->subDays(30))->count();
        $pending = User::whereNull('password')->count();
        $beta = User::whereIn('account_type', ['beta', 'trial'])->count();

        return [
            Stat::make('Comptes', $total)->description($beta.' en bêta ou essai · '.$pending.' invitation(s) en attente'),
            Stat::make('Actifs sur 30 jours', $active)->description('comptes connectés au moins une fois'),
            Stat::make('Base de données', Usage::human(Usage::databaseBytes()))->description('Compte Indé’Form'),
            Stat::make('Sauvegardes', Usage::human(Usage::backupsBytes()))->description(config('compte.backup_days').' jours conservés'),
        ];
    }
}
