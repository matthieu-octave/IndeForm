@extends('layouts.app')

@section('content')
    <section class="page-heading"><div><h1>Profil de l’entreprise</h1><p class="muted">Coordonnées utilisées dans vos exports de facturation.</p></div></section>
    <article class="panel form-panel">
        <form method="POST" action="{{ route('business.update') }}" class="stack-form">
            @csrf @method('PUT')
            <label>Nom commercial<input name="name" value="{{ old('name', $profile->name) }}" required maxlength="160"></label>
            <label>Nom légal<input name="legal_name" value="{{ old('legal_name', $profile->legal_name) }}" maxlength="160"></label>
            <label>SIRET<input name="siret" inputmode="numeric" pattern="[0-9]{14}" value="{{ old('siret', $profile->siret) }}"></label>
            <label>E-mail professionnel<input type="email" name="email" value="{{ old('email', $profile->email) }}" maxlength="255"></label>
            <label>Adresse de facturation<textarea name="address" rows="3" maxlength="1000">{{ old('address', $profile->address) }}</textarea></label>
            <label>Numéro de TVA, le cas échéant<input name="vat_number" value="{{ old('vat_number', $profile->vat_number) }}" maxlength="32"></label>
            <fieldset class="lunch-break">
                <legend>Pause méridienne</legend>
                <p class="muted">Déduite des créneaux qui l’englobent : une journée 9h-17h compte 7 h, une matinée 9h-13h reste à 4 h. Laissez vide pour ne rien déduire.</p>
                <label>Début<input type="time" name="lunch_break_start" value="{{ old('lunch_break_start', $profile->exists ? $profile->lunch_break_start : config('formpilot.lunch_break.start')) }}"></label>
                <label>Fin<input type="time" name="lunch_break_end" value="{{ old('lunch_break_end', $profile->exists ? $profile->lunch_break_end : config('formpilot.lunch_break.end')) }}"></label>
            </fieldset>
            @if ($errors->any())<div class="form-errors" role="alert">{{ $errors->first() }}</div>@endif
            <button type="submit" class="button button-primary">Enregistrer</button>
        </form>
    </article>
@endsection
