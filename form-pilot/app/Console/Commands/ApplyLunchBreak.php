<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\LunchBreakRecalculator;
use Illuminate\Console\Command;

/**
 * Recalcule, avec la pause méridienne, la durée des interventions déjà enregistrées et les
 * lignes des factures encore « À finaliser ». Les factures émises ou payées ne sont jamais
 * modifiées. Sans --appliquer, la commande montre seulement ce qui changerait.
 */
class ApplyLunchBreak extends Command
{
    protected $signature = 'formpilot:pause-meridienne
        {--appliquer : enregistre les corrections (sinon simple aperçu)}
        {--compte= : limite à l’adresse d’un compte Form’Pilot}';

    protected $description = 'Déduit la pause méridienne des interventions existantes et des factures à finaliser';

    public function handle(LunchBreakRecalculator $recalculator): int
    {
        $apply = (bool) $this->option('appliquer');
        $users = User::query()
            ->when($this->option('compte'), fn ($query, $email) => $query->where('email', mb_strtolower($email)))
            ->get();

        if ($users->isEmpty()) {
            $this->error('Aucun compte trouvé.');

            return self::FAILURE;
        }

        $result = $recalculator->run($users, $apply);

        if ($result['rows'] === []) {
            $this->info('Aucune intervention à corriger.');
        } else {
            $this->table(['Compte', 'Date', 'Créneau', 'Durée', 'Facture'], array_map(fn (array $row) => [
                $row['user']->email,
                $row['intervention']->scheduled_on->format('d/m/Y'),
                substr($row['intervention']->starts_at, 0, 5).'-'.substr($row['intervention']->ends_at, 0, 5),
                self::hours($row['intervention']->duration_minutes).' → '.self::hours($row['minutes']),
                $row['intervention']->invoiceLine ? 'facture à finaliser n° '.$row['intervention']->invoiceLine->invoice_id : '—',
            ], $result['rows']));
            $this->info(($apply ? 'Corrigées : ' : 'À corriger : ').count($result['rows']).' intervention(s), '
                .($apply ? $result['invoices'].' facture(s) à finaliser recalculée(s).' : 'relancez avec --appliquer pour enregistrer.'));
        }

        if ($result['locked'] > 0) {
            $this->warn("{$result['locked']} intervention(s) dans une facture émise ou payée : laissées telles quelles.");
        }

        return self::SUCCESS;
    }

    private static function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, ',', '').' h';
    }
}
