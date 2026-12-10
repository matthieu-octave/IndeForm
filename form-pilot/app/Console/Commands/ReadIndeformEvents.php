<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Indeform;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lit le journal d'événements du Compte Indé'Form (spec § 5.4) et applique ceux qui concernent Form'Pilot.
 * Aujourd'hui : workspace.deleted (compte supprimé depuis la console) → effacement des données de la personne.
 * Traitement idempotent : relire un événement déjà appliqué ne fait rien.
 */
class ReadIndeformEvents extends Command
{
    public const CURSOR_KEY = 'indeform.events_cursor';

    protected $signature = 'formpilot:lire-journal-compte';

    protected $description = 'Applique les événements du Compte Indé’Form (comptes supprimés)';

    public function handle(): int
    {
        if (! Indeform::enabled()) {
            $this->line('Connexion unique inactive : rien à lire.');

            return self::SUCCESS;
        }

        $cursor = (int) Cache::get(self::CURSOR_KEY, 0);
        do {
            $page = Indeform::events($cursor);
            if ($page === null) {
                $this->warn('Compte Indé’Form injoignable ou accès refusé : nouvel essai au prochain passage.');

                return self::FAILURE;
            }
            foreach ($page['events'] as $event) {
                if (($event['type'] ?? null) === 'workspace.deleted' && ! empty($event['payload']['user'])) {
                    $this->purgeUser((string) $event['payload']['user']);
                }
            }
            $cursor = max($cursor, (int) $page['next_cursor']);
            Cache::forever(self::CURSOR_KEY, $cursor);
        } while ($page['has_more'] ?? false);

        return self::SUCCESS;
    }

    /**
     * Efface la personne et toutes ses données. Refusé si elle a des factures émises ou payées :
     * leur conservation est une obligation comptable, l'effacement se fera alors à la main.
     */
    private function purgeUser(string $uuid): void
    {
        $user = User::firstWhere('uuid', $uuid);
        if (! $user) {
            return; // inconnu ici, ou déjà effacé
        }

        $issued = DB::table('invoices')->where('user_id', $user->id)->where('status', '!=', 'draft')->count();
        if ($issued > 0) {
            Log::warning("Compte supprimé sur le Compte Indé'Form mais conservé dans Form'Pilot : {$issued} facture(s) émise(s).", ['user_id' => $user->id, 'uuid' => $uuid]);
            $this->warn("{$user->email} : {$issued} facture(s) émise(s), données conservées.");

            return;
        }

        DB::transaction(function () use ($user) {
            $id = $user->id;
            $interventions = DB::table('interventions')->where('user_id', $id)->pluck('id');
            DB::table('invoice_lines')->where('user_id', $id)->delete();
            DB::table('invoices')->where('user_id', $id)->delete();
            DB::table('calendar_conflicts')->whereIn('intervention_id', $interventions)->delete();
            DB::table('interventions')->where('user_id', $id)->delete();
            DB::table('calendar_sync_runs')->where('user_id', $id)->delete();
            DB::table('calendar_connections')->where('user_id', $id)->delete();
            DB::table('clients')->where('user_id', $id)->delete();
            DB::table('business_profiles')->where('user_id', $id)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();
            $user->delete();
        });
        Log::info("Compte supprimé sur le Compte Indé'Form : données Form'Pilot effacées.", ['uuid' => $uuid]);
        $this->info("{$user->email} : données effacées.");
    }
}
