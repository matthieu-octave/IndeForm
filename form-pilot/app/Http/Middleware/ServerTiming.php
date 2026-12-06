<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mesure du temps serveur : ajoute un en-tête Server-Timing (visible dans l'onglet Réseau du navigateur)
 * avec la durée totale côté PHP, les requêtes SQL et les appels HTTP sortants (Compte, agendas).
 * Ne contient que des durées et des nombres, aucune donnée.
 */
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $sqlCount = 0;
        $sqlMs = 0.0;
        $httpCount = 0;
        $httpMs = 0.0;
        $httpStarted = null;

        DB::listen(function (QueryExecuted $query) use (&$sqlCount, &$sqlMs) {
            $sqlCount++;
            $sqlMs += $query->time;
        });
        Event::listen(RequestSending::class, function () use (&$httpStarted) {
            $httpStarted = microtime(true);
        });
        $httpDone = function () use (&$httpStarted, &$httpCount, &$httpMs) {
            if ($httpStarted !== null) {
                $httpCount++;
                $httpMs += (microtime(true) - $httpStarted) * 1000;
                $httpStarted = null;
            }
        };
        Event::listen(ResponseReceived::class, $httpDone);
        Event::listen(ConnectionFailed::class, $httpDone);

        $response = $next($request);

        $start = defined('LARAVEL_START') ? LARAVEL_START : $request->server('REQUEST_TIME_FLOAT');
        $metrics = [
            sprintf('app;dur=%.1f;desc="PHP total"', (microtime(true) - $start) * 1000),
            sprintf('db;dur=%.1f;desc="%d SQL"', $sqlMs, $sqlCount),
        ];
        if ($httpCount > 0) {
            $metrics[] = sprintf('http;dur=%.1f;desc="%d appel(s) sortant(s)"', $httpMs, $httpCount);
        }
        $response->headers->set('Server-Timing', implode(', ', $metrics), false);

        return $response;
    }
}
