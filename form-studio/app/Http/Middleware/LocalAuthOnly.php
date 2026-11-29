<?php

namespace App\Http\Middleware;

use App\Support\Indeform;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Écrans propres à la connexion locale (inscription, mot de passe…) : retirés en connexion unique. */
class LocalAuthOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Indeform::enabled(), 404);

        return $next($request);
    }
}
