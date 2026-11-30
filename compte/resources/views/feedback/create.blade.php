@extends('layouts.app')
@section('title', 'Nouveau retour')
@section('content')
@php($F = \App\Models\Feedback::class)
<div>
    <p class="eyebrow">Bêta Indé’Form</p>
    <h1>Nouveau retour</h1>
    <p class="muted">Quelques questions pour bien comprendre ce qui se passe. <a href="{{ route('feedback.index') }}">Voir mes retours</a></p>
</div>

<section class="panel">
    <form class="form" method="post" action="{{ route('feedback.store') }}" enctype="multipart/form-data" id="feedback-form">
        @csrf
        <fieldset class="choices">
            <legend>De quoi s’agit-il ?</legend>
            @foreach (['bug' => 'Un bug, quelque chose ne marche pas', 'idea' => 'Une suggestion d’amélioration', 'question' => 'Une question'] as $value => $label)
                <label class="check"><input type="radio" name="kind" value="{{ $value }}" @checked(old('kind', 'bug') === $value) required> {{ $label }}</label>
            @endforeach
        </fieldset>

        <label>Module concerné
            <select name="module" required>
                @foreach ($F::MODULES as $value => $label)
                    <option value="{{ $value }}" @selected(old('module', $module) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>Titre<input name="subject" value="{{ old('subject') }}" required maxlength="150" placeholder="Ex. : le bouton Enregistrer ne répond pas sur une intervention">
            <span class="muted small">En quelques mots.</span></label>

        <label class="bug-only">Que faisiez-vous juste avant ?
            <textarea name="context" rows="3" maxlength="5000" placeholder="Ex. : j’ai ouvert une intervention, modifié la date puis cliqué sur Enregistrer.">{{ old('context') }}</textarea></label>

        <label><span data-label-bug>Que s’est-il passé ?</span><span data-label-other hidden>Votre message</span>
            <textarea name="description" rows="4" required maxlength="10000" placeholder="Ce que vous avez vu : message d’erreur, page blanche, chiffre faux…">{{ old('description') }}</textarea></label>

        <label class="bug-only">Que vous attendiez-vous à voir ? <span class="muted small">(facultatif)</span>
            <textarea name="expected" rows="2" maxlength="5000">{{ old('expected') }}</textarea></label>

        <fieldset class="choices bug-only">
            <legend>Le problème se reproduit-il ?</legend>
            @foreach ($F::FREQUENCIES as $value => $label)
                <label class="check"><input type="radio" name="frequency" value="{{ $value }}" @checked(old('frequency') === $value)> {{ $label }}</label>
            @endforeach
            <label class="check"><input type="radio" name="frequency" value="" @checked(old('frequency', '') === '')> Je ne sais pas</label>
        </fieldset>

        <fieldset class="choices stacked">
            <legend>Criticité</legend>
            @foreach ($F::SEVERITIES as $value => $label)
                <label class="check"><input type="radio" name="severity" value="{{ $value }}" @checked(old('severity', 'major') === $value) required> <span><strong>{{ $label }}</strong> <span class="muted">: {{ $F::SEVERITY_HELP[$value] }}</span></span></label>
            @endforeach
        </fieldset>

        <label>Page concernée <span class="muted small">(remplie automatiquement si vous venez d’un module)</span>
            <input type="url" name="page_url" value="{{ old('page_url', $page) }}" maxlength="2000" placeholder="https://pilot-indeform.mowd.fr/…"></label>

        <label>Capture d’écran <span class="muted small">(facultatif, image de 5 Mo au plus)</span>
            <input type="file" name="screenshot" accept="image/png,image/jpeg,image/webp,image/gif"></label>

        <p class="form-help">Votre navigateur et votre appareil sont joints automatiquement pour aider au diagnostic.</p>
        <button class="btn primary">Envoyer</button>
    </form>
</section>

<script>
(() => {
    const form = document.getElementById('feedback-form');
    const sync = () => {
        const bug = form.querySelector('input[name=kind]:checked')?.value === 'bug';
        form.querySelectorAll('.bug-only').forEach(el => el.hidden = !bug);
        form.querySelector('[data-label-bug]').hidden = !bug;
        form.querySelector('[data-label-other]').hidden = bug;
    };
    form.querySelectorAll('input[name=kind]').forEach(el => el.addEventListener('change', sync));
    sync();
})();
</script>
@endsection
