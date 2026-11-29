@extends('layouts.app', ['title' => $title.' · Form’Pilot'])

@section('content')
    <article class="panel form-panel">
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <p>
            <a class="button button-primary" href="{{ $accountUrl }}">Aller sur mon compte Indé’Form</a>
            @auth <a class="button button-secondary" href="{{ route('dashboard') }}">Réessayer</a>@endauth
        </p>
    </article>
@endsection
