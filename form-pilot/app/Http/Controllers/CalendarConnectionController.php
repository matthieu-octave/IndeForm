<?php

namespace App\Http\Controllers;

use App\Models\CalendarConflict;
use App\Models\CalendarConnection;
use App\Models\CalendarSyncRun;
use App\Models\Intervention;
use App\Services\CalendarSyncService;
use App\Services\GoogleCalendarOAuthService;
use App\Services\OutlookCalendarOAuthService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CalendarConnectionController extends Controller
{
    public function __construct(
        private readonly GoogleCalendarOAuthService $google,
        private readonly OutlookCalendarOAuthService $outlook,
    ) {}

    public function index(Request $request)
    {
        $from = now()->subMonthNoOverflow()->startOfMonth();
        $to = now()->addMonthsNoOverflow(2)->endOfMonth();
        $states = Intervention::forUser($request->user()->id)->with(['client', 'invoiceLine', 'calendarConflict'])
            ->scheduledBetween($from, $to)->get()->countBy('publication_state');

        return view('connections', [
            'pendingPublication' => $states->only(['to_publish', 'to_update', 'to_withdraw'])->sum(),
            'unpublishable' => $states->get('unpublishable', 0),
            'providers' => [
                'google' => ['label' => 'Google Agenda', 'icon' => 'G', 'configured' => $this->google->isConfigured()],
                'outlook' => ['label' => 'Outlook', 'icon' => 'M', 'configured' => $this->outlook->isConfigured()],
            ],
            'connections' => CalendarConnection::forUser($request->user()->id)->get()->keyBy('provider'),
            'runs' => CalendarSyncRun::forUser($request->user()->id)->latest('id')->paginate(12),
            'conflicts' => CalendarConflict::forUser($request->user()->id)->with('intervention.client')->whereNull('resolved_at')->latest('id')->get(),
            'defaultSyncFrom' => $from->toDateString(),
            'defaultSyncTo' => $to->toDateString(),
        ]);
    }

    public function authorizeProvider(Request $request)
    {
        $provider = $request->route('provider');
        $oauth = $this->oauth($provider);

        if (! $oauth->isConfigured()) {
            return back()->with('error', 'Renseignez les identifiants OAuth dans le fichier .env.');
        }

        $state = Str::random(64);
        $verifier = Str::random(64);
        $request->session()->put([
            "{$provider}_oauth_state" => $state,
            "{$provider}_oauth_user" => $request->user()->id,
            "{$provider}_oauth_verifier" => $verifier,
            "{$provider}_oauth_expires" => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away($oauth->authorizationUrl($state, $verifier));
    }

    public function callback(Request $request)
    {
        $provider = $request->route('provider');
        $userId = $request->user()->id;
        $oauthUser = $request->session()->pull("{$provider}_oauth_user");
        $state = $request->session()->pull("{$provider}_oauth_state");
        $verifier = $request->session()->pull("{$provider}_oauth_verifier");
        $expires = $request->session()->pull("{$provider}_oauth_expires");
        $providedState = $request->query('state');
        $code = $request->query('code');

        if ($oauthUser !== $userId || ! is_string($state) || ! is_string($providedState) || ! hash_equals($state, $providedState)
            || $expires < now()->timestamp || ! is_string($verifier)) {
            return redirect()->route('connections')->with('error', 'La session OAuth a expiré ou est invalide. Relancez la connexion.');
        }

        if (! is_string($code) || blank($code) || $request->filled('error')) {
            return redirect()->route('connections')->with('error', 'L’agenda n’a pas accordé l’autorisation.');
        }

        try {
            Cache::lock(CalendarSyncService::lockKey($userId), 1800)->block(1, fn () => $this->oauth($provider)->connect($code, $verifier, $userId));
        } catch (Throwable $exception) {
            $this->logFailure('Connexion calendrier impossible.', $provider, $exception);

            return redirect()->route('connections')->with('error', 'Connexion impossible. Vérifiez la configuration OAuth et les droits de l’agenda.');
        }

        return redirect()->route('connections')->with('success', 'Agenda connecté. Choisissez la période à importer.');
    }

    public function sync(Request $request, CalendarSyncService $service)
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'mode' => ['nullable', 'in:import,publish'],
        ]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->startOfDay();

        if ($from->diffInDays($to) >= 366) {
            return back()->with('error', 'Choisissez une période de 366 jours maximum.');
        }

        $provider = $request->route('provider');
        $connection = CalendarConnection::forUser($request->user()->id)->where('provider', $provider.'_calendar')->first();

        if (! $connection || ! $this->oauth($provider)->isConfigured()) {
            return back()->with('error', 'Connectez cet agenda avant de synchroniser.');
        }

        try {
            $result = $service->sync($connection, $from, $to, ($data['mode'] ?? 'import') === 'publish');
        } catch (Throwable $exception) {
            $this->logFailure('Synchronisation calendrier interrompue.', $provider, $exception);

            return redirect()->route('connections')->with('error', 'Synchronisation interrompue. Vérifiez la connexion et consultez le journal.');
        }

        return redirect()->route('connections')->with(
            $result['errors'] ? 'error' : 'success',
            sprintf('%d import(s), %d mise(s) à jour, %d publication(s), %d conflit(s), %d erreur(s).', $result['pulled'], $result['updated'], $result['pushed'], $result['conflicts'], $result['errors']),
        );
    }

    public function disconnect(Request $request)
    {
        try {
            Cache::lock(CalendarSyncService::lockKey($request->user()->id), 1800)->block(1, fn () => CalendarConnection::forUser($request->user()->id)->where('provider', $request->route('provider').'_calendar')->delete());
        } catch (Throwable) {
            return back()->with('error', 'Attendez la fin de la synchronisation avant de déconnecter l’agenda.');
        }

        return redirect()->route('connections')->with('success', 'Agenda déconnecté de Form’Pilot. Les jetons locaux ont été retirés.');
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['auto_import' => ['required', 'boolean']]);
        try {
            $updated = Cache::lock(CalendarSyncService::lockKey($request->user()->id), 1800)->block(1, fn () => CalendarConnection::forUser($request->user()->id)->where('provider', $request->route('provider').'_calendar')
                ->whereNotNull('account_key')->update($data));
        } catch (Throwable) {
            return back()->with('error', 'Attendez la fin de la synchronisation pour modifier ce réglage.');
        }

        return redirect()->route('connections')->with($updated ? 'success' : 'error', $updated ? 'Réglage de l’import automatique enregistré.' : 'Connectez cet agenda avant d’activer l’import automatique.');
    }

    public function resolve(Request $request, CalendarConflict $conflict, CalendarSyncService $service)
    {
        $data = $request->validate(['choice' => ['required', 'in:local,calendar,dismiss']]);

        try {
            $service->resolve($conflict, $data['choice']);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            $this->logFailure('Résolution de conflit impossible.', $conflict->provider, $exception);

            return back()->with('error', 'Ce conflit est en cours de traitement. Réessayez.');
        }

        return redirect()->route('connections')->with('success', 'Conflit traité.');
    }

    private function oauth(string $provider): GoogleCalendarOAuthService|OutlookCalendarOAuthService
    {
        return match ($provider) {
            'google' => $this->google,
            'outlook' => $this->outlook,
        };
    }

    private function logFailure(string $message, string $provider, Throwable $exception): void
    {
        Log::warning($message, ['provider' => $provider, 'type' => $exception::class]);
    }
}
