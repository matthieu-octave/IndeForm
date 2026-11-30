<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\Mailing;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Vérification de l'adresse e-mail : lien signé envoyé à l'inscription et après un changement d'adresse. */
class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('home')
            : view('auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->fulfill();
            AuditLog::record('email.verified', $request->user());
        }

        return redirect()->route('home')->with('status', 'Adresse e-mail confirmée, merci.');
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        if (! Mailing::attempt(fn () => $request->user()->sendEmailVerificationNotification())) {
            return back()->withErrors(['email' => 'L’e-mail n’a pas pu être envoyé à cette adresse. Vérifiez-la, ou écrivez à '.config('compte.publisher.email').'.']);
        }

        return back()->with('status', 'Un nouveau lien de confirmation vient d’être envoyé à '.$request->user()->email.'.');
    }
}
