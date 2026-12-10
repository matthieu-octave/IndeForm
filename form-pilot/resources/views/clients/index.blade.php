@extends('layouts.app')

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow">Référentiel</p>
            <h1>Clients</h1>
            <p class="muted">Le tarif horaire est utilisé pour préparer les montants de vos récapitulatifs de facturation.</p>
        </div>
    </section>

    <section class="content-grid form-grid">
        <article class="panel">
            <p class="eyebrow">Nouveau client</p>
            <h2>Ajouter un client</h2>
            <form method="POST" action="{{ route('clients.store') }}" class="stack-form">
                @csrf
                <label>Raison sociale / nom<input name="name" value="{{ old('name') }}" required maxlength="160"></label>
                <label>Nom utilisé dans l’agenda<input name="calendar_name" value="{{ old('calendar_name') }}" maxlength="160" placeholder="Identique au nom si vide"><small>Ex. : MEWO. Il sert à reconnaître l’organisme dans les événements importés.</small></label>
                <label class="checkbox-line"><input type="checkbox" name="module_reference_required" value="1" @checked(old('module_reference_required'))> Référence module obligatoire dans les interventions</label>
                <label>Contact<input name="contact_name" value="{{ old('contact_name') }}" maxlength="160"></label>
                <label>E-mail de facturation<input type="email" name="billing_email" value="{{ old('billing_email') }}"></label>
                <label>Adresse de facturation<textarea name="billing_address" rows="3">{{ old('billing_address') }}</textarea></label>
                <label>Tarif horaire HT (€)<input type="number" name="hourly_rate" value="{{ old('hourly_rate') }}" min="0" step="0.01" required></label>
                <fieldset class="lunch-break">
                    <legend>Pause méridienne chez ce client</legend>
                    <p class="muted">Laissez vide pour utiliser celle du <a href="{{ route('business.edit') }}">Profil de l’entreprise</a>. Elle est déduite des créneaux qui l’englobent.</p>
                    <label>Début<input type="time" name="lunch_break_start" value="{{ old('lunch_break_start', null) }}"></label>
                    <label>Fin<input type="time" name="lunch_break_end" value="{{ old('lunch_break_end', null) }}"></label>
                </fieldset>
                <label class="checkbox-line"><input type="checkbox" name="active" value="1" @checked(old('active', true))> Client actif</label>
                @if ($errors->any())<div class="form-errors">{{ $errors->first() }}</div>@endif
                <button class="button button-primary" type="submit">Ajouter le client</button>
            </form>
        </article>

        <article class="panel panel-wide">
            <div class="panel-heading"><div><p class="eyebrow">Portefeuille</p><h2>{{ $clients->count() }} client{{ $clients->count() > 1 ? 's' : '' }}</h2></div></div>
            @if ($clients->isNotEmpty())
                <div class="table-wrap"><table class="responsive-table">
                    <thead><tr><th>Client</th><th>Convention calendrier</th><th>Tarif HT</th><th>État</th><th></th></tr></thead>
                    <tbody>@foreach ($clients as $client)
                        <tr>
                            <td class="cell-main" data-label="Client"><strong>{{ $client->name }}</strong><small>{{ $client->billing_email }}</small></td>
                            <td class="cell-main" data-label="Convention calendrier"><strong>{{ $client->calendar_display_name }}</strong><small>{{ $client->module_reference_required ? 'Référence module requise' : 'Référence module facultative' }}</small></td>
                            <td data-label="Tarif HT">{{ number_format($client->hourly_rate_cents / 100, 2, ',', ' ') }} €/h</td>
                            <td data-label="État"><span class="badge {{ $client->active ? 'badge-confirmed' : 'badge-cancelled' }}">{{ $client->active ? 'Actif' : 'Inactif' }}</span></td>
                            <td class="row-actions"><a class="text-link" href="{{ route('invoices.index', ['client' => $client->id]) }}">Voir les factures</a><a class="text-link" href="{{ route('clients.edit', $client) }}">Modifier</a>
                                <form method="POST" action="{{ route('clients.destroy', $client) }}" onsubmit="return confirm('Supprimer ce client ?')">@csrf @method('DELETE')<button class="link-button" type="submit">Supprimer</button></form>
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <div class="empty-state">Ajoutez votre premier organisme de formation pour commencer à planifier.</div>
            @endif
        </article>
    </section>
@endsection
