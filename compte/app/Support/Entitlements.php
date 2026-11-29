<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceModule;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Activation des modules d'un espace. Toute modification des droits passe par ici
 * (console d'administration aujourd'hui, abonnement Stripe plus tard).
 */
class Entitlements
{
    /** Délai de lecture seule après la fin d'un essai ou d'un abonnement. */
    public const GRACE_DAYS = 30;

    /** $by : administrateur à l'origine du changement (null pour une opération automatique). */
    public static function grant(Workspace $workspace, string $code, string $status = 'active', string $source = 'manual', ?Carbon $endsAt = null, ?User $by = null): WorkspaceModule
    {
        self::assertAllowed($workspace, $code, $status);

        $row = WorkspaceModule::updateOrCreate(
            ['workspace_id' => $workspace->id, 'module_code' => $code],
            ['status' => $status, 'source' => $source, 'starts_at' => now(), 'ends_at' => $endsAt],
        );
        AuditLog::record('modules.changed', $by, $workspace);

        return $row;
    }

    /**
     * Règle de lancement : l'option Studio exige Pilot actif, sauf pour les comptes internes.
     *
     * @throws ValidationException
     */
    public static function assertAllowed(Workspace $workspace, string $code, string $status): void
    {
        if ($code !== 'studio' || ! in_array($status, WorkspaceModule::ACCESS_STATUSES, true)) {
            return;
        }
        if ($workspace->owner?->account_type === 'internal') {
            return;
        }
        $pilot = $workspace->entitlements()->where('module_code', 'pilot')->first();
        if (! $pilot?->grantsAccess()) {
            throw ValidationException::withMessages(['module_code' => 'Form’Studio ne peut être activé que sur un espace où Form’Pilot est actif.']);
        }
    }

    /**
     * Tâche quotidienne : un essai ou un abonnement arrivé à échéance passe en lecture seule
     * pendant 30 jours, puis est suspendu.
     *
     * @return array{grace: int, suspended: int}
     */
    public static function expire(): array
    {
        $now = now();
        $suspended = WorkspaceModule::where('status', 'grace')->whereNotNull('ends_at')->where('ends_at', '<=', $now)
            ->update(['status' => 'suspended', 'updated_at' => $now]);
        $grace = 0;

        // La lecture seule court à partir de l'échéance prévue, même si la tâche passe en retard.
        $expired = WorkspaceModule::whereIn('status', ['trial', 'active'])->whereNotNull('ends_at')->where('ends_at', '<=', $now)->get();
        foreach ($expired as $row) {
            $graceEnd = $row->ends_at->copy()->addDays(self::GRACE_DAYS);
            if ($graceEnd->lessThanOrEqualTo($now)) {
                $row->update(['status' => 'suspended']);
                $suspended++;
            } else {
                $row->update(['status' => 'grace', 'ends_at' => $graceEnd]);
                $grace++;
            }
        }

        return ['grace' => $grace, 'suspended' => $suspended];
    }
}
