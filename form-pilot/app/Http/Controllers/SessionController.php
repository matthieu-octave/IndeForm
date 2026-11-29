<?php

namespace App\Http\Controllers;

use App\Support\Indeform;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function create(Request $request)
    {
        if (Indeform::enabled()) {
            return app(IndeformAuthController::class)->login($request);
        }

        return view('login');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $credentials['email'] = Str::lower($credentials['email']);
        $key = 'login:'.hash('sha256', $credentials['email'].'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Trop de tentatives. Réessayez dans une minute.']);
        }

        RateLimiter::hit($key, 60);

        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Identifiants incorrects.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request)
    {
        $user = $request->user();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Connexion unique : on ferme aussi la session du Compte Indé'Form, qui révoque tous les jetons.
        if (Indeform::enabled()) {
            if ($user) {
                Indeform::forgetTokens($user);
            }

            return redirect()->away(Indeform::logoutUrl());
        }

        return redirect()->route('login');
    }
}
