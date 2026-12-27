<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mowd\IndeformDatadog\Datadog;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes de sécurité HTTP communs à toutes les pages. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        // Aucune ressource externe, sauf Datadog si la mesure navigateur est active : styles et scripts de l'application uniquement (scripts en ligne limités aux confirmations).
        // La console d'administration (Filament : Livewire + Alpine) a besoin d'évaluer des expressions JavaScript.
        $eval = $request->is('admin', 'admin/*', 'livewire*') ? " 'unsafe-eval'" : '';
        $response->headers->set('Content-Security-Policy', Datadog::csp("default-src 'self'; script-src 'self' 'unsafe-inline'{$eval}; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'"));
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
