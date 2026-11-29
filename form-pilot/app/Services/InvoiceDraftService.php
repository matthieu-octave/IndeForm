<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Intervention;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InvoiceDraftService
{
    /**
     * Generates or completes one draft per client for a calendar month.
     * Only confirmed, billable, not-yet-invoiced interventions are included.
     */
    public function createForMonth(string $month, int $userId): Collection
    {
        $period = Carbon::createFromFormat('Y-m', $month)->startOfMonth();

        return DB::transaction(function () use ($period, $userId) {
            $interventions = Intervention::forUser($userId)
                ->with('client')
                ->billable()
                ->scheduledBetween($period, $period->copy()->endOfMonth())
                ->whereDoesntHave('invoiceLine')
                ->orderBy('scheduled_on')
                ->lockForUpdate()
                ->get()
                ->groupBy('client_id');

            return $interventions->map(function (Collection $clientInterventions) use ($period, $userId) {
                /** @var Client $client */
                $client = $clientInterventions->first()->client;

                $invoice = Invoice::forUser($userId)
                    ->where('client_id', $client->id)
                    ->whereDate('period', $period->toDateString())
                    ->where('status', 'draft')
                    ->lockForUpdate()
                    ->first();

                if (! $invoice) {
                    $invoice = Invoice::forUser($userId)->create([
                        'client_id' => $client->id,
                        'period' => $period->toDateString(),
                        'status' => 'draft',
                    ]);
                }

                foreach ($clientInterventions as $intervention) {
                    $subtotal = (int) round($intervention->duration_minutes / 60 * $client->hourly_rate_cents);

                    $invoice->lines()->forUser($userId)->create([
                        'intervention_id' => $intervention->id,
                        'description' => $intervention->billing_designation,
                        'service_date' => $intervention->scheduled_on,
                        'quantity_minutes' => $intervention->duration_minutes,
                        'unit_price_cents' => $client->hourly_rate_cents,
                        'subtotal_cents' => $subtotal,
                        'planning_snapshot' => InvoiceLine::planningFields($intervention),
                    ]);
                }

                $total = (int) $invoice->lines()->sum('subtotal_cents');
                $invoice->update(['subtotal_cents' => $total, 'total_cents' => $total]);

                return $invoice->fresh(['client', 'lines']);
            })->values();
        }, 3);
    }
}
