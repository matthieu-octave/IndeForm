@extends('layouts.app', ['title' => 'Mentions légales · Form’Pilot'])

@section('content')
@php($p = config('formpilot.publisher'))
@php($h = config('formpilot.host'))
<article class="panel legal">
    <h1>Mentions légales</h1>

    <h2>Éditeur</h2>
    <p>Form’Pilot est un service de la solution Indé’Form, édité par<br>
        <strong>{{ $p['name'] }}</strong>, nom commercial <strong>{{ $p['trade_name'] }}</strong><br>
        {{ $p['status'] }}<br>
        SIRET : {{ $p['siret'] }}<br>
        Adresse : {{ $p['address'] }}<br>
        Contact : <a href="mailto:{{ $p['email'] }}">{{ $p['email'] }}</a></p>
    <p>Directeur de la publication : {{ $p['director'] }}.</p>

    <h2>Hébergement</h2>
    <p>{{ $h['name'] }}, {{ $h['address'] }}<br>
        Téléphone : {{ $h['phone'] }} · <a href="{{ $h['website'] }}" rel="noopener">{{ $h['website'] }}</a><br>
        Les données sont hébergées {{ $h['data_location'] }}.</p>

    <h2>Propriété intellectuelle</h2>
    <p>L’application Form’Pilot et sa présentation sont la propriété de {{ $p['trade_name'] }}.
        Les données que vous saisissez ou importez (clients, interventions, préparations de facturation) restent votre propriété.</p>

    <h2>Données personnelles</h2>
    <p>Voir la <a href="{{ route('legal.privacy') }}">politique de confidentialité</a>.</p>

    <p class="muted">Dernière mise à jour : 29 novembre 2026.</p>
</article>
@endsection
