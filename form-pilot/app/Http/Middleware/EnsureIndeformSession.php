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

    protected function graceResponse(): RedirectResponse
    {
        return back()->with('error', 'Votre accès Form’Pilot est terminé : vos données restent consultables et exportables, mais ne peuvent plus être modifiées.');
    }
}
