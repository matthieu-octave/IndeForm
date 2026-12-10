@extends('layouts.app')
@section('title', 'Choisir mon mot de passe')
@section('content')
<article class="panel form-panel">
    <h1>Bienvenue sur Indé’Form</h1>
<form class="form" method="post" action="{{ route('invitation.store') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <p class="muted">Choisissez le mot de passe qui vous servira à vous connecter à tous les modules.</p>
    <label>Adresse e-mail
        <input type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username">
        @error('email')<span class="error">{{ $message }}</span>@enderror
    </label>
    <label>Mot de passe (12 caractères minimum)
        <input type="password" name="password" required autofocus autocomplete="new-password">
        @error('password')<span class="error">{{ $message }}</span>@enderror
    </label>
    <label>Confirmer le mot de passe
        <input type="password" name="password_confirmation" required autocomplete="new-password">
    </label>
    <div class="actions"><button class="btn primary">Enregistrer et accéder à mon compte</button></div>
</form>
</article>
@endsection
