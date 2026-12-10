<?php

namespace App\Http\Controllers;

use App\Actions\CreateAccount;
use App\Models\AuditLog;
use App\Models\Module;
use App\Support\Tokens;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Inscription ouverte à tous, sur invitation (code), ou fermée. */
    public static function registrationAvailable(): bool
    {
        return config('compte.registration_open') || config('compte.invite_code') !== null;
    }

    public function showRegister(): View
    {
        abort_unless(self::registrationAvailable(), 404);

        return view('auth.register', ['needsCode' => ! config('compte.registration_open')]);
    }

    public function register(Request $request, CreateAccount $createAccount): RedirectResponse
    {
        abort_unless(self::registrationAvailable(), 404);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
        if (! config('compte.registration_open')) {
            $rules['invite_code'] = ['required', 'string', function ($attribute, $value, $fail) {
                if (! hash_equals((string) config('compte.invite_code'), (string) $value)) {
                    $fail('Code d’invitation incorrect.');
                }
            }];
        }
        $data = $request->validate($rules);

        $user = $createAccount($data['name'], $data['email'], $data['password']);
        event(new Registered($user)); // envoie l'e-mail de vérification

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            AuditLog::record('login.failed');

            return back()->withErrors(['email' => 'Identifiants incorrects.'])->onlyInput('email');
        }

        $user = $request->user();
        if ($user->isSuspended()) {
            Auth::logout();

            return back()->withErrors(['email' => 'Ce compte est suspendu. Contactez '.config('compte.publisher.email').'.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('login', $user);

        return redirect()->intended(route('home'));
    }

    /**
     * Déconnexion globale : ferme la session du Compte, invalide « se souvenir de moi »
     * et révoque tous les jetons des modules (constaté par chacun en 15 minutes au plus).
     */
    public function logout(Request $request): RedirectResponse
    {
        $this->closeSession($request);

        return redirect()->route('login');
    }

    /**
     * GET /deconnexion?retour=<url du module> : appelé par un module après sa propre déconnexion.
     * Le retour n'est accepté que vers l'adresse d'un module du catalogue (pas de redirection ouverte).
     */
    public function logoutFromModule(Request $request): RedirectResponse
    {
        if ($request->user()) {
            $this->closeSession($request);
        }

        $back = self::safeModuleUrl($request->query('retour'));

        return $back ? redirect()->away($back) : redirect()->route('login')->with('status', 'Vous êtes déconnecté.');
    }

    public static function safeModuleUrl(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }
        // Les modules envoient l'adresse sans « https:// » (pare-feu de l'hébergeur, voir Indeform::logoutUrl).
        if (preg_match('#^[a-z0-9.-]+(?::\d+)?(?:/|$)#i', $url)) {
            $url = 'https://'.$url;
        }
        if (! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $known = Module::whereNotNull('base_url')->pluck('base_url')
            ->map(fn ($base) => strtolower((string) parse_url($base, PHP_URL_HOST)))->filter();

        return $known->contains($host) ? $url : null;
    }

    private function closeSession(Request $request): void
    {
        $user = $request->user();
        Auth::guard('web')->logout(); // renouvelle aussi le jeton « se souvenir de moi »
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user) {
            Tokens::revokeAll($user);
            AuditLog::record('logout', $user);
        }
    }
}
