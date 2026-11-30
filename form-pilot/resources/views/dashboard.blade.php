@extends('layouts.app')

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow">Pilotage</p>
            <h1>Pilotez votre mois en toute clarté.</h1>
            <p class="muted">Suivez vos interventions et préparez votre récapitulatif de facturation pour {{ $period->locale('fr')->translatedFormat('F Y') }}.</p>
        </div>
        <a class="button button-primary" href="{{ route('agenda.index') }}">Ouvrir l’agenda</a>
    </section>

    <section class="stats-grid" aria-label="Indicateurs du mois">
        <article class="stat-card">
            <span class="stat-label">Heures planifiées</span>
            <strong>{{ number_format($plannedHours, 1, ',', ' ') }} h</strong>
            <span class="stat-detail">toutes interventions confondues</span>
        </article>
        <article class="stat-card">
            <span class="stat-label">Interventions confirmées</span>
            <strong>{{ $confirmedCount }}</strong>
            <span class="stat-detail">facturables ce mois-ci</span>
        </article>
        <article class="stat-card stat-accent">
            <span class="stat-label">CA prévisionnel</span>
            <strong>{{ number_format($estimatedRevenue / 100, 2, ',', ' ') }} €</strong>
            <span class="stat-detail">hors règles de TVA et frais</span>
        </article>
    </section>

    <section class="content-grid">
        <article class="panel panel-wide">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">Planning</p>
                    <h2>Prochaines interventions</h2>
                </div>
                <a class="text-link" href="{{ route('agenda.index') }}">Ouvrir l’agenda</a>
            </div>
            @forelse ($upcomingInterventions as $intervention)
                <div class="timeline-row">
                    <div class="date-chip"><strong>{{ $intervention->scheduled_on->format('d') }}</strong><span>{{ $intervention->scheduled_on->locale('fr')->translatedFormat('M') }}</span></div>
                    <div class="timeline-main">
                        <strong>{{ $intervention->calendar_label }}</strong>
                        <span>{{ substr($intervention->starts_at, 0, 5) }}–{{ substr($intervention->ends_at, 0, 5) }} · {{ $intervention->client->name }}</span>
                    </div>
                    <span class="badge badge-{{ $intervention->status }}">{{ $intervention->status_label }}</span>
                </div>
            @empty
                <div class="empty-state">Aucune intervention à venir. Commencez par créer un client, puis ajoutez une intervention.</div>
            @endforelse
        </article>

        <aside class="panel">
            <p class="eyebrow">Démarrage</p>
            <h2>Votre flux de travail</h2>
            <ol class="check-list">
                <li><span>1</span><div><strong>Créez vos clients</strong><small>et renseignez leur tarif horaire.</small></div></li>
                <li><span>2</span><div><strong>Planifiez puis confirmez</strong><small>seules les interventions confirmées seront facturées.</small></div></li>
                <li><span>3</span><div><strong>Préparez vos récapitulatifs</strong><small>par client et par mois.</small></div></li>
            </ol>
            <a class="button button-secondary full-width" href="{{ route('clients.index') }}">Gérer les clients</a>
        </aside>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <p class="eyebrow">Facturation</p>
                <h2>Activité récente</h2>
            </div>
            <a class="text-link" href="{{ route('invoices.index') }}">Ouvrir la facturation</a>
        </div>
        @if ($recentInvoices->isNotEmpty())
            <div class="table-wrap">
                <table class="responsive-table">
                    <thead><tr><th>Client</th><th>Période</th><th>Lignes</th><th class="amount">Total</th><th>État</th></tr></thead>
                    <tbody>
                    @foreach ($recentInvoices as $invoice)
                        <tr>
                            <td class="cell-main" data-label="Client"><strong>{{ $invoice->client->name }}</strong></td>
                            <td data-label="Période">{{ $invoice->period->locale('fr')->translatedFormat('F Y') }}</td>
                            <td data-label="Lignes">{{ $invoice->lines()->count() }}</td>
                            <td class="amount" data-label="Total">{{ number_format($invoice->total_cents / 100, 2, ',', ' ') }} €</td>
                            <td data-label="État"><span class="badge {{ $invoice->status === 'draft' ? 'badge-draft' : 'badge-confirmed' }}">{{ $invoice->status_label }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="muted">Vos préparations apparaîtront ici après génération depuis les interventions confirmées.</p>
        @endif
    </section>

    @if ($pendingInterventions->isNotEmpty())
        <dialog class="validation-dialog" id="dashboard-validation" open aria-labelledby="validation-title">
            <div class="dialog-heading">
                <div>
                    <p class="eyebrow">Contrôle du planning</p>
                    <h2 id="validation-title">{{ $pendingInterventions->count() }} intervention{{ $pendingInterventions->count() > 1 ? 's' : '' }} à valider</h2>
                    <p class="muted">Vérifiez les éléments importés avant de les confirmer et de les rendre disponibles pour la facturation.</p>
                </div>
                <form method="dialog"><button class="dialog-close" type="submit" aria-label="Fermer">×</button></form>
            </div>
            <form method="POST" action="{{ route('interventions.validate-pending') }}">
                @csrf
                @error('intervention_ids')<p class="form-errors" role="alert">Sélectionnez au moins une intervention à confirmer.</p>@enderror
                <div class="validation-list">
                    @foreach ($pendingInterventions as $intervention)
                        <label class="validation-row">
                            @if ($intervention->isComplete())
                                <input type="checkbox" name="intervention_ids[]" value="{{ $intervention->id }}">
                            @else
                                <input type="checkbox" disabled aria-label="À compléter avant validation">
                            @endif
                            <span>
                                <strong>{{ $intervention->scheduled_on->format('d/m/Y') }} · {{ substr($intervention->starts_at, 0, 5) }}–{{ substr($intervention->ends_at, 0, 5) }}</strong>
                                <small>{{ $intervention->calendar_label }}</small>
                                @unless ($intervention->isComplete())
                                    <small class="invoiced-note">À compléter : {{ blank($intervention->group_name) ? 'groupe' : 'référence module' }} manquant · <a href="{{ route('interventions.edit', $intervention) }}">Compléter</a></small>
                                @endunless
                            </span>
                        </label>
                    @endforeach
                </div>
                <div class="dialog-actions">
                    <button class="button button-primary" type="submit">Valider la sélection</button>
                    <button class="button button-secondary" type="submit" formmethod="dialog">Plus tard</button>
                </div>
            </form>
        </dialog>
        @push('scripts')
            <script>
                const pendingInterventionsDialog = document.getElementById('dashboard-validation');
                if (pendingInterventionsDialog && typeof pendingInterventionsDialog.showModal === 'function') {
                    pendingInterventionsDialog.removeAttribute('open');
                    pendingInterventionsDialog.showModal();
                }
            </script>
        @endpush
    @endif
@endsection
