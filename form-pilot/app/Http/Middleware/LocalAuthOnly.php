<?php

namespace App\Http\Middleware;

use App\Support\Indeform;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Connexion par mot de passe propre à Form'Pilot : inexistante quand la connexion unique est active. */
class LocalAuthOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Indeform::enabled(), 404);

        return $next($request);
    }
}
