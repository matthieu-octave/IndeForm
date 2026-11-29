@extends('layouts.app')
@section('title', 'Tableau de bord')
@section('content')
<div class="head">
    <div>
        <p class="eyebrow">Portail Indé’Form</p>
        <h1>Bonjour {{ $user->name }}</h1>
        <p class="muted">{{ $workspace?->legal_name ?: $workspace?->name }} · votre espace Indé’Form</p>
    </div>
</div>

<div class="tiles">
    @foreach ($tiles as $tile)
        @php($m = $tile['module'])
        @php($e = $tile['entitlement'])
        <section class="tile {{ $tile['state'] }}">
            <div class="tile-head">
                <x-indeform::mark :module="$m->code" />
                <h2>{{ $m->name }}</h2>
                @if ($tile['state'] === 'soon')
                    <span class="tag muted">Bientôt</span>
                @elseif ($tile['state'] === 'on')
                    @if ($e->status === 'active' && (\Mowd\IndeformUi\Suite::modules()[$m->code]['preview'] ?? false))
                        <span class="tag info">Preview</span>
                    @else
                        <span class="tag {{ $e->status === 'active' ? '' : 'warn' }}">{{ \App\Models\WorkspaceModule::STATUSES[$e->status] }}</span>
                    @endif
                @elseif ($e)
                    <span class="tag late">{{ \App\Models\WorkspaceModule::STATUSES[$e->status] ?? $e->status }}</span>
                @else
                    <span class="tag muted">Non activé</span>
                @endif
            </div>
            <p class="muted small">{{ $m->tagline }}</p>
            @if ($tile['state'] === 'on')
                @if ($e->ends_at)
                    <p class="small">{{ $e->status === 'grace' ? 'Lecture seule jusqu’au' : 'Accès jusqu’au' }} {{ $e->ends_at->translatedFormat('j F Y') }}</p>
                @endif
                <div class="figures muted">Les chiffres clés de {{ $m->name }} s’afficheront ici dès que le module sera relié à votre compte.</div>
                <div class="actions"><a class="btn primary" href="{{ $m->base_url }}" rel="noopener">Ouvrir {{ $m->name }}</a></div>
            @elseif ($tile['state'] === 'off')
                <div class="actions"><a class="btn" href="mailto:{{ config('compte.publisher.email') }}?subject={{ rawurlencode('Activer '.$m->name) }}">Demander l’accès</a></div>
            @endif
        </section>
    @endforeach
</div>

@if (collect($setup)->contains('done', false))
<section class="panel">
    <h2>Compléter votre compte</h2>
    <ul class="checklist">
        @foreach ($setup as $item)
            <li class="{{ $item['done'] ? 'done' : '' }}">{{ $item['label'] }}</li>
        @endforeach
    </ul>
    <div><a class="btn" href="{{ route('account.show') }}">Aller à Mon compte</a></div>
</section>
@endif
@endsection
