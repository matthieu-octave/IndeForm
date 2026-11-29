@extends('layouts.app')
@section('title', 'Autoriser une application')
@section('content')
{{-- Affiché seulement pour une application extérieure : les modules Indé’Form sont autorisés d’office. --}}
<article class="panel form-panel">
    <h1>Autoriser {{ $client->name }} ?</h1>
    <p>Cette application demande l’accès à votre compte Indé’Form :</p>
    @if (count($scopes) > 0)
        <ul>@foreach ($scopes as $scope)<li>{{ $scope->description }}</li>@endforeach</ul>
    @endif
    <div class="actions">
        <form method="post" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="{{ $request->state }}">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="btn primary">Autoriser</button>
        </form>
        <form method="post" action="{{ route('passport.authorizations.deny') }}">
            @csrf @method('delete')
            <input type="hidden" name="state" value="{{ $request->state }}">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="btn">Refuser</button>
        </form>
    </div>
</article>
@endsection
