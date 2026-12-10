@extends('layouts.app')

@section('content')
    <section class="page-heading agenda-heading">
        <div>
            <p class="eyebrow">Planning intégré</p>
            <h1>Agenda des interventions</h1>
            <p class="muted">Cliquez sur un créneau libre pour planifier une intervention. Chaque intervention indique sa source ou son état de publication dans l’agenda.</p>
        </div>
        <div class="agenda-heading-actions">
            <a class="button button-secondary" href="{{ route('agenda.index', ['week' => $weekStart->copy()->subWeek()->toDateString()]) }}" aria-label="Semaine précédente">← <span class="label-long">Semaine précédente</span><span class="label-short">Précédente</span></a>
            <a class="button button-primary" href="{{ route('agenda.index', ['week' => now()->toDateString()]) }}">Aujourd’hui</a>
            <a class="button button-secondary" href="{{ route('agenda.index', ['week' => $weekStart->copy()->addWeek()->toDateString()]) }}" aria-label="Semaine suivante"><span class="label-long">Semaine suivante</span><span class="label-short">Suivante</span> →</a>
        </div>
    </section>

    <section class="panel agenda-panel">
        <div class="panel-heading">
            <div>
                <p class="eyebrow">{{ $weekStart->locale('fr')->translatedFormat('d F') }} — {{ $weekEnd->locale('fr')->translatedFormat('d F Y') }}</p>
                <h2>Votre semaine de formation</h2>
            </div>
            <a class="text-link" href="{{ route('interventions.index', ['month' => $weekStart->format('Y-m')]) }}">Voir la liste et les préparations</a>
        </div>

        @if ($clients->isEmpty())
            <div class="empty-state">Créez d’abord un <a href="{{ route('clients.index') }}">organisme client actif</a> pour pouvoir planifier dans l’agenda.</div>
        @endif
            <div class="agenda-scroll">
                <div class="week-calendar" style="--days: {{ $days->count() }};">
                    <div class="week-time-header">Heure</div>
                    @foreach ($days as $day)
                        <div class="week-day-header @if ($day->isToday()) is-today @endif">
                            <span>{{ $day->locale('fr')->translatedFormat('D') }}</span>
                            <strong>{{ $day->format('d') }}</strong>
                        </div>
                    @endforeach

                    @foreach ($hours as $hour)
                        <div class="week-time-label">{{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }}:00</div>
                        @foreach ($days as $day)
                            @php($slotKey = $day->toDateString().'-'.str_pad((string) $hour, 2, '0', STR_PAD_LEFT))
                            <div class="week-slot @if ($day->isToday()) is-today @endif">
                                @if ($clients->isNotEmpty())
                                    <button class="week-slot-trigger" type="button" data-date="{{ $day->toDateString() }}" data-start="{{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }}:00" data-end="{{ $hour === 23 ? '23:59' : str_pad((string) ($hour + 1), 2, '0', STR_PAD_LEFT).':00' }}" aria-label="Ajouter une intervention le {{ $day->locale('fr')->translatedFormat('l d F') }} à {{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }} heures"></button>
                                @endif
                                @foreach ($interventionsByDayAndHour->get($slotKey, collect()) as $intervention)
                                    @php($place = $eventLayout[$intervention->id])
                                    <a class="agenda-event agenda-event-{{ $intervention->status }} week-event @if ($place['span'] < 50) is-short @endif" style="--offset: {{ $place['offset'] }}; --span: {{ $place['span'] }}; --lane: {{ $place['lane'] }}; --lanes: {{ $place['lanes'] }};" href="{{ $intervention->invoiceLine ? route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')]) : route('interventions.edit', $intervention) }}" title="{{ substr($intervention->starts_at, 0, 5) }}–{{ substr($intervention->ends_at, 0, 5) }} · {{ $intervention->calendar_label }}">
                                        @if ($place['pause_offset'] !== null)
                                            <i class="week-event-pause" style="--pause-offset: {{ $place['pause_offset'] }}; --pause-span: {{ $place['pause_span'] }};" aria-hidden="true"><b>Pause</b></i>
                                        @endif
                                        <strong>{{ substr($intervention->starts_at, 0, 5) }}–{{ substr($intervention->ends_at, 0, 5) }} <em>· {{ str_replace('.', ',', (string) round($intervention->duration_minutes / 60, 2)) }} h</em></strong>
                                        <span>{{ $intervention->calendar_label }}</span>
                                        @if ($intervention->publication_state === 'imported')
                                            <small>{{ $intervention->source === 'google_calendar' ? 'Google Agenda' : 'Outlook' }}</small>
                                        @elseif ($intervention->publication_state !== 'local')
                                            <small class="pub-state pub-state-{{ $intervention->publication_state }}">{{ $intervention->publication_label }}</small>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
            {{-- Sur téléphone, la grille horaire est remplacée par une liste jour par jour. --}}
            <ol class="agenda-day-list">
                @foreach ($days as $day)
                    @php($dayInterventions = $interventionsByDayAndHour->filter(fn ($items, $key) => str_starts_with($key, $day->toDateString().'-'))->flatten())
                    <li class="agenda-day @if ($day->isToday()) is-today @endif">
                        <div class="agenda-day-heading">
                            <div><span>{{ $day->locale('fr')->translatedFormat('l') }}</span><strong>{{ $day->locale('fr')->translatedFormat('d F') }}</strong></div>
                            @if ($clients->isNotEmpty())
                                <button class="button button-secondary agenda-day-add" type="button" data-date="{{ $day->toDateString() }}" data-start="09:00" data-end="12:00" aria-label="Ajouter une intervention le {{ $day->locale('fr')->translatedFormat('l d F') }}">+ Ajouter</button>
                            @endif
                        </div>
                        @forelse ($dayInterventions as $intervention)
                            <a class="agenda-event agenda-event-{{ $intervention->status }}" href="{{ $intervention->invoiceLine ? route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')]) : route('interventions.edit', $intervention) }}">
                                <strong>{{ substr($intervention->starts_at, 0, 5) }}–{{ substr($intervention->ends_at, 0, 5) }}</strong>
                                <span>{{ $intervention->calendar_label }}</span>
                                @if ($intervention->publication_state === 'imported')
                                    <small>{{ $intervention->source === 'google_calendar' ? 'Google Agenda' : 'Outlook' }}</small>
                                @elseif ($intervention->publication_state !== 'local')
                                    <small class="pub-state pub-state-{{ $intervention->publication_state }}">{{ $intervention->publication_label }}</small>
                                @endif
                            </a>
                        @empty
                            <p class="agenda-day-empty">Aucune intervention</p>
                        @endforelse
                    </li>
                @endforeach
            </ol>
            <p class="form-help agenda-grid-help">Un clic sur un créneau ouvre le formulaire avec la date et l’heure déjà renseignées. La durée reste calculée à partir des horaires saisis.</p>
    </section>

    @if ($clients->isNotEmpty())
        <dialog id="agenda-intervention-dialog" class="agenda-dialog" aria-labelledby="agenda-form-title" data-reopen="{{ old('return_to') === 'agenda' && $errors->any() ? 'true' : 'false' }}">
            <div class="dialog-heading">
                <div><p class="eyebrow">Nouvelle intervention</p><h2 id="agenda-form-title">Planifier depuis l’agenda</h2></div>
                <form method="dialog"><button class="dialog-close" type="submit" aria-label="Fermer">×</button></form>
            </div>
            <form method="POST" action="{{ route('interventions.store') }}" class="agenda-form">
                @csrf
                <input type="hidden" name="return_to" value="agenda">
                @if (old('return_to') === 'agenda' && $errors->any())
                    <div class="form-errors agenda-form-wide" role="alert">{{ $errors->first() }}</div>
                @endif
                <label>Organisme
                    <select name="client_id" id="agenda-client" required>
                        <option value="">Sélectionner…</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" data-reference-required="{{ $client->module_reference_required ? 'true' : 'false' }}" @selected(old('client_id') == $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Groupe<input name="group_name" required maxlength="120" placeholder="Ex. : EADL" value="{{ old('group_name') }}"></label>
                <label>Référence module<input name="module_reference" id="agenda-module-reference" maxlength="120" placeholder="Ex. : BC01-UA03" value="{{ old('module_reference') }}" aria-describedby="agenda-reference-help"></label>
                <p id="agenda-reference-help" class="form-help form-help-tight">Optionnelle, sauf lorsque l’organisme l’exige.</p>
                <label class="agenda-form-wide">Intitulé du module<input name="title" required maxlength="255" placeholder="Ex. : Architecture Hexagonale" value="{{ old('title') }}"></label>
                <label>Date<input type="date" name="scheduled_on" id="agenda-date" value="{{ old('scheduled_on') }}" required></label>
                <label>Début<input type="time" name="starts_at" id="agenda-start" value="{{ old('starts_at') }}" required></label>
                <label>Fin<input type="time" name="ends_at" id="agenda-end" value="{{ old('ends_at') }}" required></label>
                <label>Lieu / visio<input name="location" maxlength="255" value="{{ old('location') }}"></label>
                <label>État<select name="status">@foreach (\App\Models\Intervention::STATUS_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('status', 'planned') === $value)>{{ $label }}</option>@endforeach</select></label>
                <label class="checkbox-line"><input type="checkbox" name="is_billable" value="1" @checked(old('return_to') !== 'agenda' || old('is_billable'))> À facturer</label>
                <div class="dialog-actions agenda-form-actions"><button class="button button-primary" type="submit">Ajouter au planning</button><button class="button button-secondary" type="submit" formmethod="dialog" formnovalidate>Annuler</button></div>
            </form>
        </dialog>
    @endif
@endsection

@push('scripts')
    <script>
        (() => {
            const dialog = document.getElementById('agenda-intervention-dialog');
            if (!dialog) return;
            const date = document.getElementById('agenda-date');
            const start = document.getElementById('agenda-start');
            const end = document.getElementById('agenda-end');
            const client = document.getElementById('agenda-client');
            const reference = document.getElementById('agenda-module-reference');
            const referenceHelp = document.getElementById('agenda-reference-help');

            document.querySelectorAll('.week-slot-trigger, .agenda-day-add').forEach((slot) => {
                slot.addEventListener('click', () => {
                    date.value = slot.dataset.date;
                    start.value = slot.dataset.start;
                    end.value = slot.dataset.end;
                    dialog.showModal();
                });
            });

            function updateReferenceRequirement() {
                const option = client.options[client.selectedIndex];
                const isRequired = option?.dataset.referenceRequired === 'true';
                reference.required = isRequired;
                referenceHelp.textContent = isRequired
                    ? 'Référence requise pour cet organisme.'
                    : 'Optionnelle, sauf lorsque l’organisme l’exige.';
            }

            client.addEventListener('change', updateReferenceRequirement);
            updateReferenceRequirement();
            if (dialog.dataset.reopen === 'true') dialog.showModal();
        })();
    </script>
@endpush
