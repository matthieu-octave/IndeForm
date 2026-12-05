<?php

namespace App\Http\Middleware;

use App\Http\Controllers\IndeformAuthController;
use Illuminate\Http\RedirectResponse;
use Mowd\IndeformSso\Http\Middleware\EnsureIndeformSession as BaseEnsureIndeformSession;

/** Revérification périodique de la session auprès du Compte (voir shared/indeform-sso). */
class EnsureIndeformSession extends BaseEnsureIndeformSession
{
    protected function syncUser(array $me): void
    {
        IndeformAuthController::syncUser($me);
    }

    // L'export (GET) et la suppression de ses données (RGPD) restent possibles en lecture seule.
    protected function graceAllowedRoutes(): array
    {
        return ['logout', 'account.destroy'];
    }

    protected function graceResponse(): RedirectResponse
    {
        return back()->withErrors(['grace' => 'Votre abonnement Form’Studio est terminé : vos données restent consultables et exportables, mais ne peuvent plus être modifiées.']);
    }
}
