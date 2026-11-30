@extends('layouts.app')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Facturation</h1>
            <p class="muted">Retrouvez vos préparations et suivez vos factures émises ou payées.</p>
        </div>
    </section>

    <section class="panel invoice-callout">
        <div>
            <p class="eyebrow">{{ \Carbon\Carbon::createFromFormat('Y-m', $generationMonth)->locale('fr')->translatedFormat('F Y') }}</p>
            <h2>Préparer le récapitulatif</h2>
            <p>Cette opération est réexécutable : seules les nouvelles interventions non encore intégrées seront ajoutées.</p>
        </div>
        <form method="POST" action="{{ route('invoices.store') }}" class="generation-form">
            @csrf
            <label>Mois à préparer<input type="month" name="month" value="{{ $generationMonth }}" required></label>
            <button class="button button-primary" type="submit">Créer les préparations</button>
        </form>
    </section>

    <article class="panel">
        <div class="panel-heading">
            <h2>Registre des factures</h2>
        </div>
        <form method="GET" class="filter-form">
            <label>Mois<input type="month" name="month" value="{{ $filterMonth }}"></label>
            <label>Client<select name="client"><option value="">Tous les clients</option>@foreach($clients as $client)<option value="{{ $client->id }}" @selected($filterClientId == $client->id)>{{ $client->name }}</option>@endforeach</select></label>
            <label>État<select name="status"><option value="">Tous les états</option><option value="draft" @selected($filterStatus === 'draft')>À finaliser</option><option value="issued" @selected($filterStatus === 'issued')>Émise</option><option value="paid" @selected($filterStatus === 'paid')>Payée</option></select></label>
            <button class="button button-secondary" type="submit">Filtrer</button>
            @if($filterMonth || $filterClientId || $filterStatus)<a class="text-link" href="{{ route('invoices.index') }}">Réinitialiser</a>@endif
        </form>

        @if($invoices->isNotEmpty())
            <div class="table-wrap"><table class="responsive-table">
                <thead><tr><th>Client</th><th>Période</th><th>Prestations</th><th>Temps</th><th class="amount">Montant HT</th><th>État</th><th></th></tr></thead>
                <tbody>@foreach($invoices as $invoice)
                    <tr>
                        <td class="cell-main" data-label="Client"><strong>{{ $invoice->client->name }}</strong><small>{{ $invoice->client->billing_email }}</small></td>
                        <td data-label="Période">{{ $invoice->period->locale('fr')->translatedFormat('F Y') }}</td>
                        <td data-label="Prestations">{{ $invoice->lines->count() }} intervention{{ $invoice->lines->count() > 1 ? 's' : '' }}</td>
                        <td data-label="Temps">{{ number_format($invoice->lines->sum('quantity_minutes') / 60, 2, ',', ' ') }} h</td>
                        <td class="amount" data-label="Montant HT"><strong>{{ number_format($invoice->total_cents / 100, 2, ',', ' ') }} €</strong></td>
                        <td data-label="État"><span class="badge {{ $invoice->status === 'draft' ? 'badge-draft' : 'badge-confirmed' }}">{{ $invoice->status_label }}</span>@if ($invoice->number)<small>{{ $invoice->number }}</small>@endif</td>
                        <td class="row-actions"><a class="text-link" href="{{ route('invoices.show', $invoice) }}">Voir</a>@if ($invoice->status === 'draft')<form method="POST" action="{{ route('invoices.destroy', $invoice) }}" onsubmit="return confirm('Supprimer cette préparation ?')">@csrf @method('DELETE')<button class="link-button" type="submit">Supprimer</button></form>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <p class="legal-note">Form’Pilot prépare vos éléments de calcul. La numérotation, l’édition PDF et les paramètres légaux resteront gérés dans votre outil de facturation avant toute émission.</p>
        @else
            <div class="empty-state">Aucun résultat pour ces filtres. Pour créer une préparation, confirmez d’abord vos interventions.</div>
        @endif
    </article>
@endsection
