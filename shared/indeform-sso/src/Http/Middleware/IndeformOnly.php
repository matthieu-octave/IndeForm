<?php

namespace Mowd\IndeformSso\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mowd\IndeformSso\Indeform;
use Symfony\Component\HttpFoundation\Response;

/** Routes de la connexion unique : inexistantes en connexion locale (AUTH_MODE=local). */
class IndeformOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Indeform::enabled(), 404);

        return $next($request);
    }
}
