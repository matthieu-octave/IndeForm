@extends('layouts.app')
@section('title', $title)
@section('content')
<article class="panel form-panel">
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <div class="actions">
        <a class="btn primary" href="{{ $accountUrl }}">Aller sur mon compte Indé’Form</a>
        @auth<a class="btn" href="{{ route('modules.index') }}">Réessayer</a>@endauth
    </div>
</article>
@endsection
