<?php

namespace App\Services;

use App\Models\Intervention;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recalcule, avec la pause méridienne en vigueur (celle du client, sinon celle du profil),
 * la durée des interventions enregistrées et les lignes des factures encore « À finaliser ».
 * Les factures émises ou payées ne sont jamais modifiées.
 */
class LunchBreakRecalculator
{
    public function __construct(private readonly WorkDuration $workDuration) {}

    /**
     * @param  Collection<int, User>  $users
     * @return array{rows: array<int, array{user: User, intervention: Intervention, minutes: int}>, locked: int, invoices: int}
     */
    public function run(Collection $users, bool $apply, ?int $clientId = null): array
    {
        $rows = [];
        $locked = 0;
        $touchedInvoices = [];

        foreach ($users as $user) {
            $this->workDuration->forget($user->id);

            $interventions = Intervention::forUser($user->id)
                ->with('invoiceLine.invoice')
                ->where('status', '!=', 'cancelled')
                ->when($clientId, fn ($query) => $query->where('client_id', $clientId))
                ->orderBy('scheduled_on')
                ->get();

            foreach ($interventions as $intervention) {
                $minutes = $this->workDuration->minutes($user->id, $intervention->starts_at, $intervention->ends_at, $intervention->client_id);
                if ($minutes === $intervention->duration_minutes) {
                    continue;
                }

                $line = $intervention->invoiceLine;
                if ($line && $line->invoice?->status !== 'draft') {
                    $locked++;

                    continue;
                }

                $rows[] = ['user' => $user, 'intervention' => clone $intervention, 'minutes' => $minutes];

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

        return ['rows' => $rows, 'locked' => $locked, 'invoices' => count($touchedInvoices)];
    }
}
