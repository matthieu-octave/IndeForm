<?php

namespace Mowd\IndeformSso\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Mowd\IndeformSso\Indeform;
use Symfony\Component\HttpFoundation\Response;

/**
 * Connexion unique : toutes les 15 minutes au plus, revérifie la session auprès du Compte Indé'Form
 * (GET /api/v1/me, en renouvelant le jeton si besoin). C'est ce qui propage une déconnexion
 * ou un changement de droits sans worker (spec § 4.3, étape 5).
 *  - jeton refusé : déconnexion locale ;
 *  - module absent, suspendu ou résilié : page d'information ;
 *  - module en lecture seule (grace) : seules les lectures et l'export passent.
 *
 * Chaque module en fournit une sous-classe : synchronisation de l'utilisateur local, routes autorisées
 * en lecture seule et message.
 */
abstract class EnsureIndeformSession
{
    /** Crée ou met à jour l'utilisateur local à partir d'une réponse /me. */
    abstract protected function syncUser(array $me): void;

    /** Réponse quand une écriture est refusée en lecture seule. */
    abstract protected function graceResponse(): RedirectResponse;

    /** Routes qui restent permises en écriture en lecture seule. */
    protected function graceAllowedRoutes(): array
    {
        return ['logout'];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! Indeform::enabled() || ! $user) {
            return $next($request);
        }

        $checkedAt = (int) $request->session()->get('indeform.checked_at', 0);
        if (now()->getTimestamp() - $checkedAt >= config('indeform.check_minutes') * 60) {
            $result = $this->check($user);
            if ($result === 'revoked') {
                Indeform::forgetTokens($user);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('indeform_error', 'Votre session Indé’Form a pris fin. Reconnectez-vous.');
            }
        }

        $status = $request->session()->get('indeform.module_status', 'none');
        if (! in_array($status, Indeform::ACCESS_STATUSES, true)) {
            return redirect()->route('indeform.unavailable');
        }
        if ($status === 'grace' && ! $request->isMethodSafe() && ! $request->routeIs(...$this->graceAllowedRoutes())) {
            return $this->graceResponse();
        }

        return $next($request);
    }

    /** @return 'ok'|'revoked'|'unreachable' */
    private function check($user): string
    {
        if (! $user->indeform_access_token || $user->indeform_token_expires_at?->isPast()) {
            $refresh = Indeform::refresh($user);
            if ($refresh !== 'ok') {
                return $this->unreachableOr($refresh);
            }
        }

        $me = Indeform::me($user->indeform_access_token);
        if ($me['status'] === 401) {
            $refresh = Indeform::refresh($user);
            if ($refresh !== 'ok') {
                return $this->unreachableOr($refresh);
            }
            $me = Indeform::me($user->indeform_access_token);
        }

        if ($me['status'] === 200 && isset($me['body']['user']['uuid']) && $me['body']['user']['uuid'] === $user->uuid) {
            $this->syncUser($me['body']);
            Indeform::rememberCheck($me['body']);

            return 'ok';
        }
        if (in_array($me['status'], [401, 403], true) || $me['status'] === 200) {
            return 'revoked';
        }

        return $this->unreachableOr('unreachable');
    }

    /**
     * Compte injoignable : on garde la session (droits de la dernière vérification) et on réessaie dans 1 minute.
     */
    private function unreachableOr(string $refresh): string
    {
        if ($refresh === 'rejected') {
            return 'revoked';
        }
        session()->put('indeform.checked_at', now()->getTimestamp() - (config('indeform.check_minutes') - 1) * 60);

        return 'unreachable';
    }
}
