@extends('layouts.app')
@section('title', $feedback->subject)
@section('content')
@php($F = \App\Models\Feedback::class)
<div>
    <p class="eyebrow"><a href="{{ route('feedback.index') }}">Mes retours</a></p>
    <h1>{{ $feedback->subject }}</h1>
    <p class="meta-line">
        <span class="tag status-{{ $feedback->status }}">{{ $feedback->statusLabel() }}</span>
        <span class="muted small">{{ $F::STATUS_HELP[$feedback->status] ?? '' }}</span>
    </p>
</div>

<section class="panel">
    <h2>Votre message</h2>
    <dl class="facts">
        <dt>Type</dt><dd>{{ $F::KINDS[$feedback->kind] }} · {{ $F::MODULES[$feedback->module] }}</dd>
        <dt>Criticité</dt><dd>{{ $F::SEVERITIES[$feedback->severity] }}</dd>
        @if ($feedback->frequency)<dt>Fréquence</dt><dd>{{ $F::FREQUENCIES[$feedback->frequency] }}</dd>@endif
        @if ($feedback->context)<dt>Ce que vous faisiez</dt><dd class="text">{{ $feedback->context }}</dd>@endif
        <dt>{{ $feedback->kind === 'bug' ? 'Ce qui s’est passé' : 'Message' }}</dt><dd class="text">{{ $feedback->description }}</dd>
        @if ($feedback->expected)<dt>Ce que vous attendiez</dt><dd class="text">{{ $feedback->expected }}</dd>@endif
        @if ($feedback->page_url)<dt>Page</dt><dd><a href="{{ $feedback->page_url }}" rel="noopener noreferrer" target="_blank">{{ $feedback->page_url }}</a></dd>@endif
        <dt>Envoyé le</dt><dd>{{ $feedback->created_at->translatedFormat('j F Y à H:i') }}</dd>
    </dl>
    @if ($feedback->screenshot_path)
        <a class="screenshot" href="{{ route('feedback.screenshot', $feedback) }}" target="_blank"><img src="{{ route('feedback.screenshot', $feedback) }}" alt="Capture d’écran jointe" loading="lazy"></a>
    @endif
</section>

<section class="panel">
    <h2>Échanges</h2>
    @if ($feedback->messages->isEmpty())
        <p class="muted">Pas encore de réponse. Vous recevrez un e-mail dès qu’il y en aura une.</p>
    @else
        <ol class="thread">
            @foreach ($feedback->messages as $m)
                @if ($m->isStatusChange())
                    <li class="event">Statut passé à <strong>{{ $F::STATUSES[$m->body] ?? $m->body }}</strong> · {{ $m->created_at->translatedFormat('j F à H:i') }}</li>
                @else
                    <li @class(['msg', 'admin' => $m->from_admin, 'mine' => ! $m->from_admin])>
                        <strong>{{ $m->from_admin ? 'Équipe Indé’Form' : 'Vous' }}</strong>
                        <span class="muted small">· {{ $m->created_at->translatedFormat('j F à H:i') }}</span>
                        <p>{{ $m->body }}</p>
                    </li>
                @endif
            @endforeach
        </ol>
    @endif

    <form class="form" method="post" action="{{ route('feedback.reply', $feedback) }}">
        @csrf
        <label>Ajouter un message<textarea name="body" rows="3" required maxlength="10000" placeholder="Une précision, une réponse à une question…">{{ old('body') }}</textarea></label>
        <button class="btn">Envoyer</button>
    </form>
</section>
@endsection
