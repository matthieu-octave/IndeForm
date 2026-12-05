<?php

namespace Mowd\IndeformSso\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mowd\IndeformSso\Indeform;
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
