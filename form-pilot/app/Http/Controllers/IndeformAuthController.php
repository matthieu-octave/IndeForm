<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Indeform;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Connexion unique par le Compte Indé'Form (AUTH_MODE=indeform), sur le modèle de Form'Studio.
 * Les comptes, invitations et mots de passe sont gérés sur le Compte ; Form'Pilot garde ses données par utilisateur.
 */
class IndeformAuthController extends Controller
{
    /** Page de connexion : renvoie directement vers le Compte, sauf après une erreur (bouton pour réessayer). */
    public function login(Request $request): View|RedirectResponse
    {
        if ($request->session()->has('indeform_error') || $request->boolean('manuel')) {
            return view('auth.indeform-login');
        }

        return redirect()->away(Indeform::authorizeUrl());
    }

    public function redirect(): RedirectResponse
    {
        return redirect()->away(Indeform::authorizeUrl());
    }

    public function callback(Request $request): View|RedirectResponse
    {
        $oauth = $request->session()->pull('indeform.oauth');
        if (! $oauth || ! is_string($request->query('state')) || ! hash_equals($oauth['state'], $request->query('state'))) {
            return $this->fail('La connexion a expiré ou n’a pas pu être vérifiée. Réessayez.');
        }
        if ($request->filled('error') || ! is_string($request->query('code'))) {
            return $this->fail('La connexion a été refusée par le Compte Indé’Form.');
        }

        $tokens = Indeform::exchangeCode($request->query('code'), $oauth['verifier']);
        $me = $tokens ? Indeform::me($tokens['access_token']) : null;
        if (! $me || $me['status'] !== 200 || ! isset($me['body']['user']['uuid'], $me['body']['user']['email'])) {
            return $this->fail('Le Compte Indé’Form ne répond pas pour l’instant. Réessayez dans quelques minutes.');
        }
        $body = $me['body'];

        if (! ($body['user']['email_verified'] ?? false)) {
            return view('auth.module-unavailable', [
                'title' => 'Adresse e-mail à confirmer',
                'message' => 'Confirmez d’abord votre adresse e-mail sur votre compte Indé’Form, puis revenez sur Form’Pilot.',
                'accountUrl' => $body['account_url'] ?? Indeform::accountUrl(),
            ]);
        }

        // Un compte Form'Pilot porte déjà cette adresse sans être relié à ce compte Indé'Form (pas encore relié,
        // ou relié à un autre compte Indé'Form) : on ne le rapproche jamais par e-mail, et on ne crée pas
        // non plus un compte vide à côté. L'administrateur le relie d'abord (formpilot:relier-compte).
        if (! User::where('uuid', $body['user']['uuid'])->exists()
            && User::where('email', Str::lower($body['user']['email']))->exists()) {
            return view('auth.module-unavailable', [
                'title' => 'Compte à relier',
                'message' => 'Un compte Form’Pilot existe déjà avec cette adresse, mais il n’est pas relié au compte Indé’Form avec lequel vous venez de vous connecter. Demandez à l’administrateur de le relier, puis reconnectez-vous.',
                'accountUrl' => $body['account_url'] ?? Indeform::accountUrl(),
            ]);
        }

        $user = self::syncUser($body);
        Indeform::storeTokens($user, $tokens);

        Auth::login($user);
        $request->session()->regenerate();
        self::rememberCheck($body);

        if (! in_array(Indeform::moduleStatus($body), Indeform::ACCESS_STATUSES, true)) {
            return redirect()->route('indeform.unavailable');
        }

        return redirect()->intended(route('dashboard'));
    }

    /** Page « Form'Pilot n'est pas activé » (module absent, suspendu ou résilié). */
    public function unavailable(): View
    {
        // Le module a peut-être été activé entre-temps : la prochaine page revérifiera tout de suite.
        session()->put('indeform.checked_at', 0);

        return view('auth.module-unavailable', [
            'title' => 'Form’Pilot n’est pas activé sur votre compte',
            'message' => 'Votre compte Indé’Form ne donne pas accès à Form’Pilot pour le moment. Vous pouvez gérer vos modules depuis votre compte.',
            'accountUrl' => Indeform::accountUrl('compte'),
        ]);
    }

    /**
     * Crée ou met à jour l'utilisateur local, toujours par UUID (jamais par e-mail).
     * Un compte créé sur le Compte Indé'Form et inconnu ici est créé à la volée, sans aucune donnée :
     * l'isolation par utilisateur (BelongsToUser) s'applique d'emblée.
     */
    public static function syncUser(array $me): User
    {
        return DB::transaction(function () use ($me) {
            $user = User::firstWhere('uuid', $me['user']['uuid']);
            if (! $user) {
                // Mot de passe local inutilisable : la connexion passe uniquement par le Compte.
                $user = (new User)->forceFill(['uuid' => $me['user']['uuid'], 'password' => Str::random(64)]);
            }
            // L'adresse est unique ici. Si un autre compte la porte déjà, on garde l'adresse actuelle
            // plutôt que de modifier l'autre compte : l'identité reste portée par l'UUID.
            $email = Str::lower($me['user']['email']);
            $taken = User::where('email', $email)->where('id', '!=', $user->id ?? 0)->exists();
            $user->forceFill([
                'name' => $me['user']['name'] ?? $user->name ?? $me['user']['email'],
                'email' => $taken && $user->email ? $user->email : $email,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            return $user;
        });
    }

    /** Garde en session le résultat de /me et l'heure de la vérification (cache de 15 minutes). */
    public static function rememberCheck(array $me): void
    {
        session()->put('indeform.checked_at', now()->getTimestamp());
        session()->put('indeform.module_status', Indeform::moduleStatus($me));
        session()->put('indeform.account_url', $me['account_url'] ?? Indeform::accountUrl());
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->with('indeform_error', $message);
    }
}
