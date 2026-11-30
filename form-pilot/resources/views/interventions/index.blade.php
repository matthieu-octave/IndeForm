@extends('layouts.app')

@section('content')
    <section class="page-heading">
        <div><p class="eyebrow">Planning</p><h1>Interventions</h1><p class="muted">Créez et confirmez les interventions qui alimenteront vos préparations de facturation.</p></div>
        <form method="GET" class="month-picker"><label for="month">Mois</label><input id="month" type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"></form>
    </section>

    <section class="panel-stack">
        @if ($clients->isEmpty())
            <div class="notice notice-error">Ajoutez d’abord un <a href="{{ route('clients.index') }}">client actif</a> avant de planifier une intervention.</div>
        @else
            <article class="panel form-panel">
                <p class="eyebrow">Nouvelle intervention</p><h2>Planifier {{ $period->locale('fr')->translatedFormat('F Y') }}</h2>
                <form method="POST" action="{{ route('interventions.store') }}" class="intervention-form">
                    @csrf
                    <label>Organisme<select name="client_id" required><option value="">Sélectionner…</option>@foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->name }}</option>@endforeach</select></label>
                    <label>Groupe<input name="group_name" value="{{ old('group_name') }}" required maxlength="120" placeholder="Ex. : EADL"></label>
                    <label>Référence module<input name="module_reference" value="{{ old('module_reference') }}" maxlength="120" placeholder="Ex. : BC01-UA03"></label>
                    <label>Intitulé du module<input name="title" value="{{ old('title', 'Formation') }}" required></label>
                    <label>Date<input type="date" name="scheduled_on" value="{{ old('scheduled_on', $period->format('Y-m-d')) }}" required></label>
                    <label>Début<input type="time" name="starts_at" value="{{ old('starts_at', '09:00') }}" required></label>
                    <label>Fin<input type="time" name="ends_at" value="{{ old('ends_at', '17:00') }}" required></label>
                    <label>Lieu / visio<input name="location" value="{{ old('location') }}"></label>
                    <label>État<select name="status">@foreach(\App\Models\Intervention::STATUS_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('status', 'confirmed') === $value)>{{ $label }}</option>@endforeach</select></label>
                    <label class="checkbox-line"><input type="checkbox" name="is_billable" value="1" @checked(old('is_billable', true))> À facturer</label>
                    <button class="button button-primary" type="submit">Ajouter</button>
                </form>
                <p class="form-help">Libellé calendrier : organisme - groupe - référence module - intitulé. La référence est optionnelle, sauf si l’organisme l’impose.</p>
                @if ($errors->any())<div class="form-errors">{{ $errors->first() }}</div>@endif
            </article>
        @endif

        <article class="panel">
            <div class="panel-heading"><div><p class="eyebrow">{{ $period->locale('fr')->translatedFormat('F Y') }}</p><h2>{{ $interventions->count() }} intervention{{ $interventions->count() > 1 ? 's' : '' }}</h2></div><a class="text-link" href="{{ route('invoices.index', ['month' => $month]) }}">Préparer le récapitulatif</a></div>
            @if ($interventions->isNotEmpty())
                <div class="table-wrap"><table class="responsive-table">
                    <thead><tr><th>Date</th><th>Intervention</th><th>Client</th><th>Horaires</th><th>Durée</th><th>État</th><th>Agenda</th><th></th></tr></thead>
                    <tbody>@foreach ($interventions as $intervention)
                        <tr>
                            <td class="cell-date" data-label="Date"><strong>{{ $intervention->scheduled_on->format('d/m') }}</strong><small>{{ $intervention->scheduled_on->locale('fr')->translatedFormat('D') }}</small></td>
                        <td class="cell-main" data-label="Intervention"><strong>{{ $intervention->calendar_label }}</strong><small>{{ $intervention->location }}</small></td>
                            <td data-label="Client">{{ $intervention->client->name }}</td>
                            <td data-label="Horaires">{{ substr($intervention->starts_at, 0, 5) }}–{{ substr($intervention->ends_at, 0, 5) }}</td>
                            <td data-label="Durée">{{ number_format($intervention->hours, 2, ',', ' ') }} h</td>
                        <td data-label="État"><span class="badge badge-{{ $intervention->status }}">{{ $intervention->status_label }}</span>@if($intervention->invoiceLine)<small class="invoiced-note">Facturée</small>@endif</td>
                            <td data-label="Agenda"><span class="badge badge-pub-{{ $intervention->publication_state }}">{{ $intervention->publication_label }}</span></td>
                            <td class="row-actions">@if(!$intervention->invoiceLine)<a class="text-link" href="{{ route('interventions.edit', $intervention) }}">Modifier</a><form method="POST" action="{{ route('interventions.destroy', $intervention) }}" onsubmit="return confirm('Supprimer cette intervention ?')">@csrf @method('DELETE')<button class="link-button" type="submit">Supprimer</button></form>@else<span class="muted">Verrouillée</span>@endif</td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <div class="empty-state">Aucune intervention en {{ $period->locale('fr')->translatedFormat('F') }}.</div>
            @endif
        </article>
    </section>
@endsection
