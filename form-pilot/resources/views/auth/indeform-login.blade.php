@extends('layouts.app', ['title' => 'Connexion · Form’Pilot'])

@section('content')
    <article class="panel form-panel">
        <h1>Connexion à Form’Pilot</h1>
        @if (session('indeform_error'))
            <div class="notice notice-error" role="alert">{{ session('indeform_error') }}</div>
        @endif
        <p>Form’Pilot fait partie de la suite Indé’Form : connectez-vous une seule fois avec votre compte Indé’Form pour accéder à tous vos modules.</p>
        <p><a class="button button-primary" href="{{ route('indeform.redirect') }}">Se connecter avec mon compte Indé’Form</a></p>
    </article>
@endsection
