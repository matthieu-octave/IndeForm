@extends('layouts.app')

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow">Préparation de facturation</p>
            <h1>{{ $invoice->client->name }}</h1>
            <p class="muted">Prestations de {{ $invoice->period->locale('fr')->translatedFormat('F Y') }}</p>
        </div>
        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('invoices.index', ['client' => $invoice->client_id]) }}">Retour au registre</a>
            <a class="button button-primary" href="{{ route('invoices.export', $invoice) }}">Exporter en CSV</a>
        </div>
    </section>

    <section class="content-grid invoice-detail-summary">
        <article class="panel"><p class="eyebrow">Client</p><h2>{{ $invoice->client->name }}</h2><p class="muted">{{ $invoice->client->contact_name }}<br>{{ $invoice->client->billing_email }}</p></article>
        <article class="panel"><p class="eyebrow">Total préparé</p><strong class="invoice-total">{{ number_format($invoice->total_cents / 100, 2, ',', ' ') }} €</strong><p class="muted">{{ $invoice->lines->count() }} prestation{{ $invoice->lines->count() > 1 ? 's' : '' }} · {{ number_format($invoice->lines->sum('quantity_minutes') / 60, 2, ',', ' ') }} h</p></article>
    </section>

    <article class="panel">
        <div class="panel-heading"><div><p class="eyebrow">Détail</p><h2>Prestations incluses</h2></div><span class="badge {{ $invoice->status === 'draft' ? 'badge-draft' : 'badge-confirmed' }}">{{ $invoice->status_label }}</span></div>
        <div class="table-wrap"><table class="responsive-table">
            <thead><tr><th>Date</th><th>Prestation</th><th>Durée</th><th>Tarif HT</th><th class="amount">Montant HT</th></tr></thead>
            <tbody>@foreach($invoice->lines as $line)
                <tr><td data-label="Date">{{ $line->service_date->format('d/m/Y') }}</td><td class="cell-main" data-label="Prestation"><strong>{{ $line->description }}</strong></td><td data-label="Durée">{{ number_format($line->quantity_minutes / 60, 2, ',', ' ') }} h</td><td data-label="Tarif HT">{{ number_format($line->unit_price_cents / 100, 2, ',', ' ') }} €/h</td><td class="amount" data-label="Montant HT">{{ number_format($line->subtotal_cents / 100, 2, ',', ' ') }} €</td></tr>
            @endforeach</tbody>
        </table></div>
    </article>

    <article class="panel follow-up-panel">
        <h2>Suivi de facturation</h2>
        @if ($errors->any())<p class="form-errors" role="alert">{{ $errors->first() }}</p>@endif
        @if ($invoice->status === 'draft')
            <p class="muted">Après avoir émis la facture dans votre outil de facturation, enregistrez ici son numéro et sa date.</p>
            <form class="generation-form" method="POST" action="{{ route('invoices.issue', $invoice) }}">
                @csrf
                <label>Numéro de facture externe<input name="number" maxlength="100" value="{{ old('number') }}" required></label>
                <label>Date d’émission<input type="date" name="issued_on" value="{{ old('issued_on', today()->toDateString()) }}" required></label>
                <button class="button button-primary" type="submit">Marquer comme émise</button>
            </form>
        @else
            <p>Facture {{ $invoice->number }} · émise le {{ $invoice->issued_on?->format('d/m/Y') }}@if ($invoice->paid_on) · payée le {{ $invoice->paid_on->format('d/m/Y') }}@endif</p>
            @if ($invoice->status === 'issued')
                <form class="generation-form" method="POST" action="{{ route('invoices.pay', $invoice) }}">
                    @csrf
                    <label>Date du paiement<input type="date" name="paid_on" value="{{ old('paid_on', today()->toDateString()) }}" required></label>
                    <button class="button button-primary" type="submit">Marquer comme payée</button>
                </form>
            @endif
        @endif
    </article>
@endsection
