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

        return view('agenda.index', [
            'clients' => Client::forUser(auth()->id())->where('active', true)->orderBy('name')->get(),
            'days' => $days,
            'hours' => range(
                min(8, (int) ($interventions->min('starts_at') ?? '08:00')),
                max(18, (int) ($interventions->max('starts_at') ?? '18:00')),
            ),
            'interventionsByDayAndHour' => $interventions->groupBy(fn (Intervention $intervention) => sprintf(
                '%s-%s',
                $intervention->scheduled_on->toDateString(),
                substr($intervention->starts_at, 0, 2),
            )),
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
        ]);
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
            'duration_minutes' => app(WorkDuration::class)->minutes($request->user()->id, $attributes['starts_at'], $attributes['ends_at']),
            'is_billable' => $request->boolean('is_billable'),
        ];
    }
}
