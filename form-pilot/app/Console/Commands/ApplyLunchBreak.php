<?php

namespace App\Console\Commands;

use App\Models\Intervention;
use App\Models\Invoice;
use App\Models\User;
use App\Services\WorkDuration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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

    public function handle(WorkDuration $workDuration): int
    {
        $apply = (bool) $this->option('appliquer');
        $users = User::query()
            ->when($this->option('compte'), fn ($query, $email) => $query->where('email', mb_strtolower($email)))
            ->get();

        if ($users->isEmpty()) {
            $this->error('Aucun compte trouvé.');

            return self::FAILURE;
        }

        $rows = [];
        $locked = 0;
        $touchedInvoices = [];

        foreach ($users as $user) {
            $interventions = Intervention::forUser($user->id)
                ->with('invoiceLine.invoice')
                ->where('status', '!=', 'cancelled')
                ->orderBy('scheduled_on')
                ->get();

            foreach ($interventions as $intervention) {
                $minutes = $workDuration->minutes($user->id, $intervention->starts_at, $intervention->ends_at);
                if ($minutes === $intervention->duration_minutes) {
                    continue;
                }

                $line = $intervention->invoiceLine;
                if ($line && $line->invoice?->status !== 'draft') {
                    $locked++;

                    continue;
                }

                $rows[] = [
                    $user->email,
                    $intervention->scheduled_on->format('d/m/Y'),
                    substr($intervention->starts_at, 0, 5).'-'.substr($intervention->ends_at, 0, 5),
                    self::hours($intervention->duration_minutes).' → '.self::hours($minutes),
                    $line ? 'facture à finaliser n° '.$line->invoice_id : '—',
                ];

                if (! $apply) {
                    continue;
                }

                DB::transaction(function () use ($intervention, $line, $minutes, &$touchedInvoices) {
                    if ($line && $line->quantity_minutes === $intervention->duration_minutes) {
                        $line->update([
                            'quantity_minutes' => $minutes,
                            'subtotal_cents' => (int) round($minutes / 60 * $line->unit_price_cents),
                        ]);
                        $touchedInvoices[$line->invoice_id] = true;
                    }

                    // Correction silencieuse : l'événement n'a pas changé, pas de retour en validation.
                    $intervention->forceFill(['duration_minutes' => $minutes])->saveQuietly();
                });
            }
        }

        foreach (array_keys($touchedInvoices) as $invoiceId) {
            $invoice = Invoice::find($invoiceId);
            $total = (int) $invoice->lines()->sum('subtotal_cents');
            $invoice->update(['subtotal_cents' => $total, 'total_cents' => $total]);
        }

        if ($rows === []) {
            $this->info('Aucune intervention à corriger.');
        } else {
            $this->table(['Compte', 'Date', 'Créneau', 'Durée', 'Facture'], $rows);
            $this->info(($apply ? 'Corrigées : ' : 'À corriger : ').count($rows).' intervention(s), '
                .($apply ? count($touchedInvoices).' facture(s) à finaliser recalculée(s).' : 'relancez avec --appliquer pour enregistrer.'));
        }

        if ($locked > 0) {
            $this->warn("$locked intervention(s) dans une facture émise ou payée : laissées telles quelles.");
        }

        return self::SUCCESS;
    }

    private static function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, ',', '').' h';
    }
}
