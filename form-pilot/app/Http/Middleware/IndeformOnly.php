<?php

namespace App\Http\Middleware;

use App\Support\Indeform;
use Closure;
use Illuminate\Http\Request;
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
