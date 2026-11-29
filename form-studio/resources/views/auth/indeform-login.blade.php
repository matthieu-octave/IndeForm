@extends('layouts.app')
@section('title', 'Connexion')
@section('content')
<article class="panel form-panel">
    <h1>Connexion</h1>
    @if (session('indeform_error'))
        <p class="flash error-box" role="alert">{{ session('indeform_error') }}</p>
    @endif
    <p>Form’Studio fait partie de la suite Indé’Form : connectez-vous une seule fois avec votre compte Indé’Form pour accéder à tous vos modules.</p>
    <div class="actions">
        <a class="btn primary" href="{{ route('indeform.redirect') }}">Se connecter avec mon compte Indé’Form</a>
    </div>
</article>
@endsection
