<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\SyncEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * GET /api/v1/events?after=<curseur> (spec § 5.4) : jeton « client credentials » d'un module, portée events:read.
 * Renvoie dans l'ordre au plus 200 événements qui concernent ce module, et next_cursor (à repasser en after).
 */
class EventsController extends Controller
{
    public const PAGE = 200;

    public function __invoke(Request $request): JsonResponse
    {
        $client = Auth::guard('api')->client();
        $module = $client ? Module::firstWhere('oauth_client_id', $client->getKey()) : null;
        if (! $module) {
            return response()->json(['error' => 'unknown_module', 'message' => 'Ce client OAuth n’est relié à aucun module.'], 403);
        }

        $after = max(0, (int) $request->query('after', 0));
        $batch = SyncEvent::where('id', '>', $after)->orderBy('id')->limit(self::PAGE)->get();
        $events = $batch->filter(fn (SyncEvent $e) => in_array($module->code, $e->payload['modules'] ?? [], true));

        return response()->json([
            'events' => $events->map->toApi()->values(),
            'next_cursor' => $batch->last()?->id ?? $after,
            'has_more' => $batch->count() === self::PAGE,
        ]);
    }
}
