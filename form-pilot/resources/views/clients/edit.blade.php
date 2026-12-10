@extends('layouts.app')

@section('content')
    <section class="page-heading"><div><p class="eyebrow">Client</p><h1>Modifier {{ $client->name }}</h1></div><a class="button button-secondary" href="{{ route('clients.index') }}">Retour aux clients</a></section>
    <article class="panel form-panel">
        <form method="POST" action="{{ route('clients.update', $client) }}" class="stack-form">
            @csrf @method('PUT')
            <label>Raison sociale / nom<input name="name" value="{{ old('name', $client->name) }}" required maxlength="160"></label>
            <label>Nom utilisé dans l’agenda<input name="calendar_name" value="{{ old('calendar_name', $client->calendar_name) }}" maxlength="160" placeholder="Identique au nom si vide"><small>Ex. : MEWO. Il sert à reconnaître l’organisme dans les événements importés.</small></label>
            <label class="checkbox-line"><input type="checkbox" name="module_reference_required" value="1" @checked(old('module_reference_required', $client->module_reference_required))> Référence module obligatoire dans les interventions</label>
            <label>Contact<input name="contact_name" value="{{ old('contact_name', $client->contact_name) }}" maxlength="160"></label>
            <label>E-mail de facturation<input type="email" name="billing_email" value="{{ old('billing_email', $client->billing_email) }}"></label>
            <label>Adresse de facturation<textarea name="billing_address" rows="3">{{ old('billing_address', $client->billing_address) }}</textarea></label>
            <label>Tarif horaire HT (€)<input type="number" name="hourly_rate" value="{{ old('hourly_rate', number_format($client->hourly_rate_cents / 100, 2, '.', '')) }}" min="0" step="0.01" required></label>
            <fieldset class="lunch-break">
                <legend>Pause méridienne chez ce client</legend>
                <p class="muted">Laissez vide pour utiliser celle du <a href="{{ route('business.edit') }}">Profil de l’entreprise</a>. Elle est déduite des créneaux qui l’englobent.</p>
                <label>Début<input type="time" name="lunch_break_start" value="{{ old('lunch_break_start', $client->lunch_break_start) }}"></label>
                <label>Fin<input type="time" name="lunch_break_end" value="{{ old('lunch_break_end', $client->lunch_break_end) }}"></label>
            </fieldset>
            <label class="checkbox-line"><input type="checkbox" name="active" value="1" @checked(old('active', $client->active))> Client actif</label>
            @if ($errors->any())<div class="form-errors">{{ $errors->first() }}</div>@endif
            <div class="form-actions"><button class="button button-primary" type="submit">Enregistrer</button><a class="button button-secondary" href="{{ route('clients.index') }}">Annuler</a></div>
        </form>
    </article>
@endsection
