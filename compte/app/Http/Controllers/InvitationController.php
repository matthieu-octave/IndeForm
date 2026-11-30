<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\InviteUser;
use App\Support\Mailing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/** Invitation : la personne choisit son mot de passe (aucun mot de passe ne transite par l'administrateur). */
class InvitationController extends Controller
{
    /**
     * Envoie (ou renvoie) l'invitation ; $by est l'administrateur à l'origine de l'envoi.
     * Renvoie false si le serveur d'e-mail a refusé l'envoi (erreur journalisée).
     */
    public static function send(User $user, ?User $by = null): bool
    {
        $token = Password::broker('invitations')->createToken($user);
        if (! Mailing::attempt(fn () => $user->notify(new InviteUser($token)))) {
            return false;
        }
        AuditLog::record('invitation.sent', $by ?? auth()->user(), $user);

        return true;
    }

    public function show(Request $request, string $token): View
    {
        return view('auth.invitation', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        // Une invitation ne sert qu'à choisir un premier mot de passe : jamais à remplacer un mot de passe existant.
        $invalid = back()->withInput($request->only('email'))
            ->withErrors(['email' => 'Ce lien d’invitation n’est plus valide. Demandez-en un nouveau à '.config('compte.publisher.email').'.']);
        $target = User::where('email', $request->input('email'))->first();
        if (! $target || ! $target->isPendingInvitation()) {
            return $invalid;
        }

        $accepted = null;
        $status = Password::broker('invitations')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use (&$accepted) {
                // Le lien reçu par e-mail prouve que l'adresse est la bonne.
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                $accepted = $user;
            },
        );

        if ($status !== Password::PASSWORD_RESET || ! $accepted) {
            return $invalid;
        }

        AuditLog::record('invitation.accepted', $accepted, $accepted);
        Auth::login($accepted);
        $request->session()->regenerate();
        $accepted->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('home')->with('status', 'Bienvenue ! Votre mot de passe est enregistré.');
    }
}
