<?php

namespace App\Http\Controllers;

use App\Models\CalendarConnection;
use App\Models\Intervention;
use App\Services\CalendarSyncService;
use App\Services\GoogleCalendarOAuthService;
use App\Services\OutlookCalendarOAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class InterventionPublicationController extends Controller
{
    public function __construct(
        private readonly GoogleCalendarOAuthService $google,
        private readonly OutlookCalendarOAuthService $outlook,
        private readonly CalendarSyncService $sync,
    ) {}

    /** Agendas connectés et utilisables pour publier. */
    public static function usableConnections(int $userId, GoogleCalendarOAuthService $google, OutlookCalendarOAuthService $outlook): Collection
    {
        return CalendarConnection::forUser($userId)->whereNotNull('account_key')->orderBy('provider')->get()
            ->filter(fn (CalendarConnection $connection) => match ($connection->provider) {
                'google_calendar' => $google->isConfigured(),
                'outlook_calendar' => $outlook->isConfigured(),
                default => false,
            })->values();
    }

    public function publish(Request $request, Intervention $intervention)
    {
        $data = $request->validate(['connection' => ['nullable', 'integer']]);
        $state = $intervention->load(['client', 'invoiceLine', 'calendarConflict'])->publication_state;

        if (! in_array($state, ['to_publish', 'excluded', 'to_update', 'to_withdraw'], true)) {
            return back()->with('error', match ($state) {
                'published' => 'Cette intervention est déjà à jour dans l’agenda.',
                'unpublishable' => Intervention::PUBLICATION_HELP['unpublishable'],
                'conflict' => Intervention::PUBLICATION_HELP['conflict'],
                'imported' => Intervention::PUBLICATION_HELP['imported'],
                default => Intervention::PUBLICATION_HELP['local'],
            });
        }

        if ($state === 'excluded' && ! $intervention->isPublishable()) {
            return back()->with('error', Intervention::PUBLICATION_HELP['unpublishable']);
        }

        if ($state === 'to_update' && $intervention->status === 'pending_validation') {
            return back()->with('error', 'Validez d’abord l’intervention : une modification venue de l’agenda est en attente.');
        }

        $connection = $this->connectionFor($request, $intervention, $data['connection'] ?? null);
        if (is_string($connection)) {
            return back()->with('error', $connection);
        }

        try {
            $result = $this->sync->publishOne($connection, $intervention);
        } catch (Throwable $exception) {
            Log::warning('Publication d’une intervention impossible.', ['provider' => $connection->provider, 'type' => $exception::class]);

            return back()->with('error', 'Publication interrompue. Vérifiez la connexion de l’agenda et réessayez.');
        }

        return back()->with(...$this->outcome($result, [
            'pushed' => 'Intervention publiée dans l’agenda.',
            'deleted' => 'Annulation transmise : l’événement est retiré de l’agenda.',
        ]));
    }

    public function withdraw(Request $request, Intervention $intervention)
    {
        $state = $intervention->load(['client', 'invoiceLine', 'calendarConflict'])->publication_state;

        if ($state === 'to_publish' || $state === 'unpublishable') {
            $intervention->update(['publish_excluded' => true]);

            return back()->with('success', 'Intervention exclue de la publication. Elle reste prévue dans Form’Pilot.');
        }

        if (! in_array($state, ['published', 'to_update'], true)) {
            return back()->with('error', match ($state) {
                'conflict' => Intervention::PUBLICATION_HELP['conflict'],
                'imported' => Intervention::PUBLICATION_HELP['imported'],
                'to_withdraw' => 'Cette intervention est annulée : publiez l’annulation pour retirer l’événement.',
                default => 'Cette intervention n’est pas dans l’agenda.',
            });
        }

        $connection = $this->connectionFor($request, $intervention, null);
        if (is_string($connection)) {
            return back()->with('error', $connection);
        }

        try {
            $result = $this->sync->withdraw($connection, $intervention);
        } catch (Throwable $exception) {
            Log::warning('Retrait d’une intervention impossible.', ['provider' => $connection->provider, 'type' => $exception::class]);

            return back()->with('error', 'Retrait interrompu. Vérifiez la connexion de l’agenda et réessayez.');
        }

        return back()->with(...$this->outcome($result, [
            'deleted' => 'Événement retiré de l’agenda. L’intervention reste prévue dans Form’Pilot et ne sera plus publiée.',
        ]));
    }

    private function connectionFor(Request $request, Intervention $intervention, ?int $connectionId): CalendarConnection|string
    {
        $connections = self::usableConnections($request->user()->id, $this->google, $this->outlook);

        if ($intervention->calendar_key) {
            return $connections->first(fn (CalendarConnection $connection) => $connection->calendarKey() === $intervention->calendar_key)
                ?? 'L’agenda de cette intervention n’est plus connecté. Reconnectez-le dans Connexions.';
        }

        if ($connectionId) {
            return $connections->firstWhere('id', $connectionId) ?? 'Choisissez un agenda connecté.';
        }

        return match ($connections->count()) {
            0 => 'Connectez un agenda dans Connexions avant de publier.',
            1 => $connections->sole(),
            default => 'Choisissez l’agenda où publier.',
        };
    }

    private function outcome(array $result, array $messages): array
    {
        foreach ($messages as $key => $message) {
            if ($result[$key] ?? 0) {
                return ['success', $message];
            }
        }

        if ($result['conflicts'] ?? 0) {
            return ['error', 'L’événement a été modifié dans l’agenda : un conflit est ouvert dans Connexions.'];
        }

        if ($result['errors'] ?? 0) {
            return ['error', 'L’agenda a refusé l’opération. Réessayez plus tard ou consultez le journal dans Connexions.'];
        }

        return ['error', 'Rien n’a été envoyé : l’intervention a changé entre-temps. Rechargez la page.'];
    }
}
