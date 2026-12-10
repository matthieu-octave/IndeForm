<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Intervention;
use App\Services\GoogleCalendarOAuthService;
use App\Services\OutlookCalendarOAuthService;
use App\Services\WorkDuration;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InterventionController extends Controller
{
    public function __construct(
        private readonly GoogleCalendarOAuthService $google,
        private readonly OutlookCalendarOAuthService $outlook,
    ) {}

    public function index(Request $request)
    {
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month), 404);

        $period = Carbon::createFromFormat('Y-m', $month)->startOfMonth();

        return view('interventions.index', [
            'clients' => Client::forUser(auth()->id())->where('active', true)->orderBy('name')->get(),
            'interventions' => Intervention::forUser($request->user()->id)
                ->with(['client', 'invoiceLine', 'calendarConflict'])
                ->scheduledBetween($period, $period->copy()->endOfMonth())
                ->orderBy('scheduled_on')
                ->orderBy('starts_at')
                ->get(),
            'month' => $month,
            'period' => $period,
        ]);
    }

    public function calendar(Request $request)
    {
        $week = $request->string('week')->toString() ?: now()->toDateString();

        try {
            $weekStart = Carbon::createFromFormat('Y-m-d', $week)->startOfWeek(Carbon::MONDAY);
        } catch (\Throwable) {
            abort(404);
        }

        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $interventions = Intervention::forUser($request->user()->id)
            ->with(['client', 'invoiceLine', 'calendarConflict'])
            ->scheduledBetween($weekStart, $weekEnd)
            ->orderBy('scheduled_on')
            ->orderBy('starts_at')
            ->get();

        $days = collect(range(0, 6))->map(fn (int $offset) => $weekStart->copy()->addDays($offset));
        $firstHour = min(8, (int) ($interventions->min('starts_at') ?? '08:00'));
        $lastHour = max(18, ...$interventions->map(
            fn (Intervention $intervention) => intdiv(max(0, self::minutesOf($intervention->ends_at) - 1), 60)
        )->all() ?: [18]);

        return view('agenda.index', [
            'clients' => Client::forUser(auth()->id())->where('active', true)->orderBy('name')->get(),
            'days' => $days,
            'hours' => range($firstHour, min(23, $lastHour)),
            'eventLayout' => $this->weekEventLayout($interventions, $request->user()->id, min(23, $lastHour)),
            'interventionsByDayAndHour' => $interventions->groupBy(fn (Intervention $intervention) => sprintf(
                '%s-%s',
                $intervention->scheduled_on->toDateString(),
                substr($intervention->starts_at, 0, 2),
            )),
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
        ]);
    }

    /**
     * Position de chaque intervention dans la grille semaine : décalage dans sa case de départ,
     * durée réelle (hauteur du bloc), colonne quand plusieurs créneaux se chevauchent le même jour,
     * et bande de pause méridienne quand elle est déduite du créneau.
     *
     * @return array<int, array{offset: int, span: int, lane: int, lanes: int, pause_offset: ?int, pause_span: ?int}>
     */
    private function weekEventLayout($interventions, int $userId, int $lastHour): array
    {
        $durations = app(WorkDuration::class);
        $layout = [];

        foreach ($interventions->groupBy(fn (Intervention $intervention) => $intervention->scheduled_on->toDateString()) as $dayItems) {
            $items = $dayItems->map(function (Intervention $intervention) use ($lastHour) {
                $start = self::minutesOf($intervention->starts_at);
                $end = min(max(self::minutesOf($intervention->ends_at), $start + 15), ($lastHour + 1) * 60);

                return ['model' => $intervention, 'start' => $start, 'end' => max($end, $start + 15)];
            })->sortBy([['start', 'asc'], ['end', 'desc']])->values();

            // Regroupe les créneaux qui se chevauchent, puis attribue une colonne à chacun.
            $cluster = [];
            $clusterEnd = -1;
            $flush = function () use (&$cluster, &$layout) {
                $laneEnds = [];
                $lanes = [];
                foreach ($cluster as $item) {
                    $lane = 0;
                    while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $item['start']) {
                        $lane++;
                    }
                    $laneEnds[$lane] = $item['end'];
                    $lanes[$item['model']->id] = $lane;
                }
                foreach ($cluster as $item) {
                    $layout[$item['model']->id] = [...$layout[$item['model']->id], 'lane' => $lanes[$item['model']->id], 'lanes' => count($laneEnds)];
                }
                $cluster = [];
            };

            foreach ($items as $item) {
                if ($cluster !== [] && $item['start'] >= $clusterEnd) {
                    $flush();
                    $clusterEnd = -1;
                }
                $cluster[] = $item;
                $clusterEnd = max($clusterEnd, $item['end']);

                $pauseOffset = $pauseSpan = null;
                if ($durations->deducted($userId, $item['model']->starts_at, $item['model']->ends_at, $item['model']->client_id) > 0) {
                    [$breakStart, $breakEnd] = $durations->breakFor($userId, $item['model']->client_id);
                    $pauseOffset = self::minutesOf($breakStart) - $item['start'];
                    $pauseSpan = self::minutesOf($breakEnd) - self::minutesOf($breakStart);
                }

                $layout[$item['model']->id] = [
                    'offset' => $item['start'] % 60,
                    'span' => $item['end'] - $item['start'],
                    'lane' => 0,
                    'lanes' => 1,
                    'pause_offset' => $pauseOffset,
                    'pause_span' => $pauseSpan,
                ];
            }
            if ($cluster !== []) {
                $flush();
            }
        }

        return $layout;
    }

    private static function minutesOf(?string $time): int
    {
        if (blank($time)) {
            return 0;
        }

        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hours * 60 + $minutes;
    }

    public function store(Request $request)
    {
        $intervention = Intervention::forUser($request->user()->id)->create([
            ...$this->validatedAttributes($request),
            'source' => 'manual',
            'external_id' => null,
            'calendar_dirty_at' => now(),
        ]);

        if ($request->input('return_to') === 'agenda') {
            return redirect()->route('agenda.index', [
                'week' => $intervention->scheduled_on->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            ])->with('success', 'Intervention ajoutée au planning.');
        }

        return redirect()->route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')])
            ->with('success', 'Intervention ajoutée.');
    }

    public function validatePending(Request $request)
    {
        $attributes = $request->validate([
            'intervention_ids' => ['required', 'array', 'min:1'],
            'intervention_ids.*' => ['integer', Rule::exists('interventions', 'id')->where('user_id', $request->user()->id)],
        ]);

        $candidates = Intervention::forUser($request->user()->id)->with('client')
            ->whereIn('id', $attributes['intervention_ids'])
            ->where('status', 'pending_validation')
            ->whereDoesntHave('invoiceLine')
            ->whereDoesntHave('calendarConflict', fn ($query) => $query->whereNull('resolved_at'))
            ->get();
        $complete = $candidates->filter(fn (Intervention $intervention) => $intervention->isComplete());
        $incompleteCount = $candidates->count() - $complete->count();

        $validatedCount = $complete->isEmpty() ? 0 : Intervention::forUser($request->user()->id)
            ->whereIn('id', $complete->modelKeys())
            ->where('status', 'pending_validation')
            ->update([
                'status' => 'confirmed',
                'updated_at' => now(),
            ]);

        $message = $validatedCount === 1
            ? 'L’intervention sélectionnée est confirmée.'
            : "{$validatedCount} interventions sélectionnées sont confirmées.";
        if ($incompleteCount) {
            $message .= " {$incompleteCount} restent à compléter (groupe ou référence module manquant) : ouvrez-les pour les compléter.";
        }

        return redirect()->route('dashboard')->with($incompleteCount ? 'error' : 'success', $message);
    }

    public function edit(Intervention $intervention)
    {
        if ($intervention->invoiceLine()->exists()) {
            return redirect()->route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')])
                ->with('error', 'Une intervention déjà placée sur une facture ne peut plus être modifiée ici.');
        }

        return view('interventions.edit', [
            'intervention' => $intervention->load(['client', 'calendarConflict']),
            'connections' => InterventionPublicationController::usableConnections(auth()->id(), $this->google, $this->outlook),
            'clients' => Client::forUser(auth()->id())->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Intervention $intervention)
    {
        if ($intervention->invoiceLine()->exists()) {
            return back()->with('error', 'Cette intervention est déjà rattachée à une facture.');
        }

        $intervention->fill($this->validatedAttributes($request));
        if ($intervention->isDirty(['client_id', 'group_name', 'module_reference', 'title', 'scheduled_on', 'starts_at', 'ends_at', 'location'])
            || ($intervention->isDirty('status') && ($intervention->status === 'cancelled' || $intervention->getOriginal('status') === 'cancelled'))) {
            $intervention->calendar_dirty_at = now();
        }
        $intervention->save();

        return redirect()->route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')])
            ->with('success', 'Intervention mise à jour.');
    }

    public function destroy(Intervention $intervention)
    {
        if ($intervention->invoiceLine()->exists()) {
            return back()->with('error', 'Cette intervention est déjà rattachée à une facture.');
        }

        $month = $intervention->scheduled_on->format('Y-m');

        if (filled($intervention->external_id) || filled($intervention->calendar_publish_id)) {
            $intervention->update([
                'status' => 'cancelled',
                'is_billable' => false,
                'calendar_dirty_at' => now(),
            ]);

            return redirect()->route('interventions.index', ['month' => $month])
                ->with('success', $intervention->calendar_owned
                    ? 'Intervention annulée. La prochaine publication transmettra l’annulation à l’agenda.'
                    : 'Intervention annulée dans Form’Pilot.');
        }

        $intervention->delete();

        return redirect()->route('interventions.index', ['month' => $month])->with('success', 'Intervention supprimée.');
    }

    private function validatedAttributes(Request $request): array
    {
        $attributes = $request->validate([
            'client_id' => ['required', Rule::exists('clients', 'id')->where('user_id', $request->user()->id)],
            'group_name' => ['required', 'string', 'max:120'],
            'module_reference' => ['nullable', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'scheduled_on' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:pending_validation,planned,confirmed,cancelled'],
            'is_billable' => ['nullable', 'boolean'],
        ]);

        $client = Client::forUser($request->user()->id)->findOrFail($attributes['client_id']);

        if ($client->module_reference_required && blank($attributes['module_reference'] ?? null)) {
            throw ValidationException::withMessages([
                'module_reference' => 'La référence du module est requise pour cet organisme.',
            ]);
        }

        $start = Carbon::createFromFormat('H:i', $attributes['starts_at']);
        $end = Carbon::createFromFormat('H:i', $attributes['ends_at']);

        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages([
                'ends_at' => 'L’heure de fin doit être postérieure à l’heure de début.',
            ]);
        }

        return [
            ...$attributes,
            'duration_minutes' => app(WorkDuration::class)->minutes($request->user()->id, $attributes['starts_at'], $attributes['ends_at'], (int) $attributes['client_id']),
            'is_billable' => $request->boolean('is_billable'),
        ];
    }
}
