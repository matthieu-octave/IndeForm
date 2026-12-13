<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Tâches planifiées déclenchées par HTTP, pour un hébergement sans cron (copie Vercel, Vercel Schedules).
 * Lance directement les commandes de la tâche demandée, sans passer par schedule:run : Vercel décale
 * chaque exécution de quelques minutes, et schedule:run ne trouverait alors aucune tâche due.
 * Désactivé (404) tant que CRON_SECRET n'est pas défini, donc sur PlanetHoster.
 */
class PlanificateurController extends Controller
{
    public function __invoke(Request $request, string $tache): JsonResponse
    {
        $secret = (string) config('formpilot.planificateur.secret');
        abort_if($secret === '', 404);
        abort_unless(hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 401);

        $commandes = config('formpilot.planificateur.taches')[$tache] ?? null;
        abort_unless(is_array($commandes), 404);

        $resultats = [];
        foreach ($commandes as $commande) {
            try {
                $resultats[$commande] = Artisan::call($commande);
            } catch (\Throwable $e) {
                report($e);
                $resultats[$commande] = 1;
            }
        }
        $echec = array_filter($resultats) !== [];
        if ($echec) {
            Log::warning("Planificateur : la tâche « {$tache} » a échoué", $resultats);
        }

        return response()->json(['tache' => $tache, 'resultats' => $resultats], $echec ? 500 : 200);
    }
}
