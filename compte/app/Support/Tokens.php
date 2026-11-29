<?php

namespace App\Support;

use App\Models\User;
use Laravel\Passport\Passport;

/** Jetons OAuth émis pour les modules (Laravel Passport). */
class Tokens
{
    /**
     * Révoque tous les jetons d'accès et de rafraîchissement de l'utilisateur :
     * chaque module le constate à sa vérification suivante (15 minutes au plus).
     */
    public static function revokeAll(User $user): void
    {
        $ids = Passport::token()->newQuery()->where('user_id', $user->getKey())->where('revoked', false)->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        Passport::token()->newQuery()->whereIn('id', $ids)->update(['revoked' => true]);
        Passport::refreshToken()->newQuery()->whereIn('access_token_id', $ids)->update(['revoked' => true]);
    }
}
