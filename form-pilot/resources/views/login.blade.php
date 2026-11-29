@extends('layouts.app')

@section('content')
    <article class="panel form-panel">
        <h1>Connexion à Form’Pilot</h1>
        <form method="POST" action="{{ route('login.store') }}" class="stack-form">
            @csrf
            <label>Adresse e-mail<input name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
            <label>Mot de passe<input name="password" type="password" autocomplete="current-password" required></label>
            @error('email')<div class="form-errors" role="alert">{{ $message }}</div>@enderror
            @error('password')<div class="form-errors" role="alert">{{ $message }}</div>@enderror
            <button type="submit" class="button button-primary">Se connecter</button>
        </form>
    </article>
@endsection
