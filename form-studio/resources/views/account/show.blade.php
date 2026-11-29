@extends('layouts.app')
@section('title', 'Mon compte')
@section('content')
<h1>Mon compte</h1>

@if ($indeform)
<section class="panel">
    <h2>Mon compte Indé’Form</h2>
    <p>Vous êtes connecté avec votre compte Indé’Form, <strong>{{ $user->name }}</strong> ({{ $user->email }}).
        Votre nom, votre adresse e-mail et votre mot de passe se modifient sur votre compte, pour tous les modules à la fois.</p>
    <div><a class="btn primary" href="{{ \App\Support\Indeform::accountUrl('compte') }}">Gérer mon compte Indé’Form</a></div>
</section>
@else
<section class="panel">
    <h2>Profil</h2>
    <form class="form" method="post" action="{{ route('account.profile') }}">
        @csrf @method('put')
        <label>Nom<input name="name" value="{{ old('name', $user->name) }}" required autocomplete="name"></label>
        <label>Adresse e-mail<input type="email" name="email" value="{{ old('email', $user->email) }}" required autocomplete="username"></label>
        <button class="btn primary">Enregistrer</button>
    </form>
</section>

<section class="panel">
    <h2>Mot de passe</h2>
    <form class="form" method="post" action="{{ route('account.password') }}">
        @csrf @method('put')
        <label>Mot de passe actuel<input type="password" name="current_password" required autocomplete="current-password"></label>
        <label>Nouveau mot de passe (10 caractères minimum)<input type="password" name="password" required autocomplete="new-password"></label>
        <label>Confirmer le nouveau mot de passe<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
        <button class="btn">Changer le mot de passe</button>
    </form>
</section>

@endif

<section class="panel">
    <h2>Mes données</h2>
    <p class="muted">Téléchargez l’ensemble de vos modules, séances, déroulés, liens et modèles personnels dans un fichier JSON.
        Chaque module peut ensuite être réimporté depuis la bibliothèque.</p>
    <div><a class="btn" href="{{ route('account.export') }}">Exporter toutes mes données</a></div>
</section>

<section class="panel danger-zone">
    @if ($indeform)
    <h2>Supprimer mes données Form’Studio</h2>
    <p>La suppression est <strong>définitive</strong> : vos modules, séances, liens et modèles personnels sont effacés de Form’Studio.
        Votre compte Indé’Form et les autres modules ne sont pas touchés. Pensez à exporter vos données avant.</p>
    @else
    <h2>Supprimer mon compte</h2>
    <p>La suppression est <strong>définitive</strong> : votre compte, vos modules, séances, liens et modèles personnels sont effacés.
        Pensez à exporter vos données avant.</p>
    @endif
    <form class="form" method="post" action="{{ route('account.destroy') }}" onsubmit="return confirm('Supprimer définitivement toutes vos données ?')">
        @csrf @method('delete')
        @unless ($indeform)
        <label>Mot de passe<input type="password" name="password" required autocomplete="current-password"></label>
        @endunless
        <label class="check"><input type="checkbox" name="confirm" value="1" required> Je comprends que mes données seront supprimées définitivement.</label>
        <button class="btn danger">{{ $indeform ? 'Supprimer mes données Form’Studio' : 'Supprimer mon compte' }}</button>
    </form>
</section>
@endsection
