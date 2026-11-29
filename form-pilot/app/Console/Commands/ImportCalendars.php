<?php

namespace App\Console\Commands;

use App\Models\CalendarConnection;
use App\Services\CalendarSyncService;
use Illuminate\Console\Command;
use Throwable;

class ImportCalendars extends Command
{
    protected $signature = 'formpilot:importer-agendas';

    protected $description = 'Importe les agendas dont l’import automatique a été activé';

    public function handle(CalendarSyncService $sync): int
    {
        $now = now();
        $from = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $to = $now->copy()->addMonthsNoOverflow(2)->endOfMonth()->startOfDay();
        $failed = false;

        foreach (CalendarConnection::where('auto_import', true)->whereNotNull('account_key')->get() as $connection) {
            try {
                $sync->sync($connection, $from, $to, automatic: true);
            } catch (Throwable $exception) {
                $failed = true;
                $this->error("Import interrompu pour {$connection->provider}. Consultez le journal.");
                logger()->warning('Import horaire interrompu.', ['provider' => $connection->provider, 'type' => $exception::class]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
