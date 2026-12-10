<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\SyncEvent;
use App\Models\User;
use App\Support\Tokens;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suppression d'un compte par un administrateur (console).
 *  - garde-fous : pas soi-même, pas un administrateur, pas un espace partagé avec d'autres membres ;
 *  - jetons révoqués (les modules déconnectent la personne en 15 minutes au plus), sessions et invitation effacées ;
 *  - accès aux modules résiliés, compte et espace marqués supprimés (suppression douce, trace gardée) ;
 *  - adresse libérée (elle pourra être réinvitée) ; l'ancienne reste dans la note interne ;
 *  - événement workspace.deleted : chaque module efface ses données à la lecture du journal.
 * Les retours bêta restent dans la console (historique).
 */
class DeleteAccount
{
    /** @throws ValidationException */
    public function __invoke(User $user, User $admin): void
    {
        self::assertDeletable($user, $admin);

        DB::transaction(function () use ($user, $admin) {
            $workspace = $user->currentWorkspace;
            $email = $user->email;
            $modules = $workspace?->entitlements()->pluck('module_code')->all() ?? [];

            Tokens::revokeAll($user);
            DB::table('invitation_tokens')->where('email', $email)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $note = trim(($user->admin_note ? $user->admin_note."\n" : '').'Supprimé le '.now()->format('d/m/Y').' par '.$admin->email." (ancienne adresse : {$email}).");
            $user->forceFill(['email' => 'supprime-'.$user->id.'@invalid.local', 'admin_note' => $note, 'remember_token' => null])->save();
            AuditLog::record('account.deleted', $admin, $user);
            $user->delete();

            if ($workspace && $workspace->owner_user_id === $user->id) {
                $workspace->entitlements()->update(['status' => 'cancelled', 'ends_at' => now(), 'updated_at' => now()]);
                $workspace->users()->detach();
                $workspace->delete();
            }

            SyncEvent::emit('workspace.deleted', $workspace, $workspace?->uuid, [
                'workspace' => $workspace?->uuid,
                'user' => $user->uuid,
                'modules' => $modules,
            ]);
        });
    }

    /** @throws ValidationException */
    public static function assertDeletable(User $user, User $admin): void
    {
        $reason = self::refusal($user, $admin);
        if ($reason !== null) {
            throw ValidationException::withMessages(['user' => $reason]);
        }
    }

    /** Raison du refus, ou null si la suppression est possible. */
    public static function refusal(User $user, User $admin): ?string
    {
        return match (true) {
            $user->is($admin) => 'Vous ne pouvez pas supprimer votre propre compte.',
            $user->is_admin => 'Ce compte a accès à la console : retirez-lui d’abord cet accès (Modifier), puis supprimez-le.',
            $user->trashed() => 'Ce compte est déjà supprimé.',
            (bool) $user->currentWorkspace?->users()->where('users.id', '!=', $user->id)->exists() => 'L’espace de ce compte a d’autres membres : suppression refusée.',
            default => null,
        };
    }
}
