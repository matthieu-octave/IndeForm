@extends('layouts.app')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Connexions calendriers</h1>
            <p class="muted">Importez les interventions horodatées. Vérifiez-les dans le pilotage avant facturation.</p>
        </div>
    </section>

    @if ($errors->any())<div class="notice notice-error" role="alert">{{ $errors->first() }}</div>@endif

    <section class="panel-stack">
        <div class="calendar-provider-grid">
            @foreach ($providers as $key => $provider)
                @php($connection = $connections->get($key.'_calendar'))
                <article class="panel integration-card">
                    <div class="integration-icon {{ $key === 'google' ? 'google' : 'microsoft' }}">{{ $provider['icon'] }}</div>
                    <h2>{{ $provider['label'] }}</h2>

                    @if (! $provider['configured'])
                        <span class="badge badge-planned">Configuration requise</span>
                        <p class="connection-note">Renseignez les identifiants OAuth dans <code>.env</code> avant de connecter votre compte.</p>
                        <p class="connection-note">URI de redirection <code>{{ config('services.'.$key.'_calendar.redirect_uri') }}</code></p>
                    @elseif (! $connection || ! $connection->account_key)
                        <span class="badge badge-planned">Prêt à connecter</span>
                        <div class="integration-actions"><a class="button button-primary" href="{{ route('connections.'.$key.'.redirect') }}">Connecter {{ $provider['label'] }}</a></div>
                    @else
                        <span class="badge badge-confirmed">Connecté{{ $connection->email ? ' · '.$connection->email : '' }}</span>
                        <p class="connection-note">{{ $connection->calendar_id === 'primary' ? 'Agenda principal' : $connection->calendar_id }}@if($connection->last_synced_at) · Dernière synchronisation {{ $connection->last_synced_at->format('d/m/Y à H:i') }}@endif</p>

                        <form class="stack-form" method="POST" action="{{ route('connections.'.$key.'.sync') }}">
                            @csrf
                            <div class="calendar-date-grid">
                                <label>Du<input type="date" name="from" value="{{ old('from', $defaultSyncFrom) }}" required></label>
                                <label>Au<input type="date" name="to" value="{{ old('to', $defaultSyncTo) }}" required></label>
                            </div>
                            <div class="calendar-actions">
                                <button class="button button-primary" type="submit" name="mode" value="import">Importer</button>
                                <button class="button button-secondary" type="submit" name="mode" value="publish">Importer et publier</button>
                            </div>
                        </form>
                        <p class="connection-note">La publication envoie les interventions locales non facturées de la période et les modifications de celles déjà publiées sur cet agenda. Les interventions marquées « Ne pas publier » ou retirées de l’agenda sont ignorées.</p>
                        <p class="connection-note"><strong>Sur la période proposée : {{ $pendingPublication }} à publier</strong>@if ($unpublishable), {{ $unpublishable }} incomplète{{ $unpublishable > 1 ? 's' : '' }} pour l’agenda (groupe ou référence manquant)@endif. Vous pouvez aussi publier une intervention seule depuis sa fiche.</p>
                        <form class="calendar-actions" method="POST" action="{{ route('connections.'.$key.'.settings') }}">
                            @csrf @method('PUT')
                            <input type="hidden" name="auto_import" value="0">
                            <label class="checkbox-line"><input type="checkbox" name="auto_import" value="1" @checked($connection->auto_import)> Import automatique horaire</label>
                            <button class="button button-secondary" type="submit">Enregistrer</button>
                        </form>
                        <p class="connection-note">L’import horaire utilise le planificateur Laravel, du début du mois précédent à la fin des deux prochains mois.</p>
                        <form method="POST" action="{{ route('connections.'.$key.'.disconnect') }}">
                            @csrf @method('DELETE')
                            <button class="link-button" type="submit">Déconnecter {{ $provider['label'] }}</button>
                        </form>
                    @endif
                </article>
            @endforeach
        </div>

        @if ($conflicts->isNotEmpty())
            <section class="panel" id="conflits">
                <h2>Conflits à examiner</h2>
                @foreach ($conflicts as $conflict)
                    <div class="calendar-conflict">
                        <strong>{{ $conflict->intervention->calendar_label }}</strong>
                        <p class="connection-note">{{ $conflict->intervention->scheduled_on->format('d/m/Y') }} · {{ substr($conflict->intervention->starts_at, 0, 5) }}–{{ substr($conflict->intervention->ends_at, 0, 5) }}</p>
                        <p>{{ match ($conflict->reason) {
                            'removed' => 'Événement supprimé ou annulé dans l’agenda.',
                            'invalid' => 'Le titre ou les horaires de l’agenda ne permettent plus le rapprochement.',
                            'invoiced' => 'L’agenda a changé après l’ajout de l’intervention à une préparation.',
                            'attendees' => 'L’événement comporte des invités. Les modifications restent dans Form’Pilot.',
                            default => 'Les versions de Form’Pilot et de l’agenda diffèrent.',
                        } }}</p>
                        @if (filled($conflict->event['title'] ?? null))
                            <p class="muted">Agenda · {{ $conflict->event['title'] }}
                                @if (filled($conflict->event['starts_at'] ?? null) && filled($conflict->event['ends_at'] ?? null))
                                    · {{ \Illuminate\Support\Carbon::parse($conflict->event['starts_at'])->setTimezone(config('app.timezone'))->format('d/m/Y H:i') }}–{{ \Illuminate\Support\Carbon::parse($conflict->event['ends_at'])->setTimezone(config('app.timezone'))->format('H:i') }}
                                @endif
                                @if (filled($conflict->event['location'] ?? null)) · {{ $conflict->event['location'] }} @endif
                            </p>
                        @endif
                        <form class="calendar-actions" method="POST" action="{{ route('connections.conflicts.resolve', $conflict) }}">
                            @csrf
                            @if ($conflict->reason === 'invoiced')
                                <button class="button button-secondary" name="choice" value="dismiss">Classer le signalement</button>
                            @else
                                <button class="button button-secondary" name="choice" value="local">Garder Form’Pilot</button>
                                @unless ($conflict->reason === 'invalid')
                                    <button class="button button-secondary" name="choice" value="calendar">Reprendre la version de l’agenda</button>
                                @endunless
                            @endif
                        </form>
                    </div>
                @endforeach
            </section>
        @endif

        <section class="panel">
            <h2>Journal des synchronisations</h2>
            @if ($runs->isEmpty())
                <p class="muted">Aucune synchronisation enregistrée.</p>
            @else
                <div class="table-wrap">
                    <table class="responsive-table">
                        <thead><tr><th>Exécution</th><th>Agenda</th><th>Période</th><th>Opération</th><th>État</th><th>Résultat</th></tr></thead>
                        <tbody>
                            @foreach ($runs as $run)
                                <tr>
                                    <td data-label="Exécution">{{ $run->created_at->format('d/m/Y H:i') }}</td>
                                    <td data-label="Agenda">{{ $run->provider === 'google_calendar' ? 'Google Agenda' : 'Outlook' }}</td>
                                    <td data-label="Période">{{ $run->from->format('d/m/Y') }} au {{ $run->to->format('d/m/Y') }}</td>
                                    <td data-label="Opération">{{ $run->publishes ? 'Import et publication' : 'Import' }}</td>
                                    <td data-label="État">{{ ['running' => 'En cours', 'complete' => 'Terminé', 'partial' => 'Partiel', 'failed' => 'Interrompu'][$run->status] }}</td>
                                    <td class="cell-main" data-label="Résultat">
                                        @if ($run->summary)
                                            {{ $run->summary['pulled'] }} ajout(s), {{ $run->summary['updated'] }} modifié(s), {{ $run->summary['pushed'] }} publié(s)
                                            <small>{{ $run->summary['unchanged'] }} inchangé(s), {{ $run->summary['skipped'] }} ignoré(s), {{ $run->summary['cancelled'] }} annulé(s), {{ $run->summary['deleted'] }} retrait(s), {{ $run->summary['conflicts'] }} conflit(s), {{ $run->summary['errors'] }} erreur(s)</small>
                                            @if ($run->summary['http_status'] ?? null)<small>Réponse HTTP {{ $run->summary['http_status'] }}</small>@endif
                                        @endif
                                        @if ($run->entries)
                                            <details>
                                                <summary>Voir {{ count($run->entries) }} opération(s)</summary>
                                                <ul>
                                                    @foreach ($run->entries as $entry)
                                                        <li>{{ ['pulled' => 'Import', 'updated' => 'Mise à jour', 'cancelled' => 'Annulation locale', 'pushed' => 'Publication', 'deleted' => 'Retrait', 'conflicts' => 'Conflit', 'errors' => 'Erreur'][$entry['outcome']] }}
                                                            @if ($entry['date']) · {{ \Illuminate\Support\Carbon::parse($entry['date'])->format('d/m/Y') }} @endif
                                                            @if ($entry['label']) · {{ $entry['label'] }} @endif
                                                            @if ($entry['intervention']) · Intervention n°{{ $entry['intervention'] }} @endif
                                                            @if ($entry['http_status']) · HTTP {{ $entry['http_status'] }} @endif
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($runs->hasPages())
                    <div class="calendar-actions">
                        @if ($runs->previousPageUrl())<a class="text-link" href="{{ $runs->previousPageUrl() }}">Précédent</a>@endif
                        @if ($runs->nextPageUrl())<a class="text-link" href="{{ $runs->nextPageUrl() }}">Suivant</a>@endif
                    </div>
                @endif
            @endif
        </section>
    </section>
@endsection
