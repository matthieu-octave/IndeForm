@extends('layouts.app')
@section('title', 'Retours bêta')
@section('content')
<div class="head-actions">
    <div>
        <p class="eyebrow">Bêta Indé’Form</p>
        <h1>Mes retours</h1>
        <p class="muted">Un bug, une idée, une question : chaque message est lu, et vous suivez ici son statut et les réponses.</p>
    </div>
    <a class="btn primary" href="{{ route('feedback.create') }}">Nouveau retour</a>
</div>

<section class="panel">
    @if ($feedback->isEmpty())
        <div class="empty-state">Vous n’avez encore envoyé aucun retour. Merci d’avance pour votre aide !</div>
    @else
        <ul class="feedback-list">
            @foreach ($feedback as $f)
                <li @class(['unread' => $f->unread_by_user])>
                    <a href="{{ route('feedback.show', $f) }}">
                        <span>
                            <strong>{{ $f->subject }}</strong><br>
                            <span class="muted small">{{ \App\Models\Feedback::KINDS[$f->kind] }} · {{ \App\Models\Feedback::MODULES[$f->module] }} · envoyé le {{ $f->created_at->translatedFormat('j F Y') }}@if ($f->unread_by_user) · <strong>nouvelle réponse</strong>@endif</span>
                        </span>
                        <span class="meta">
                            @if ($f->severity !== 'minor')<span class="tag sev-{{ $f->severity }}">{{ \App\Models\Feedback::SEVERITIES[$f->severity] }}</span>@endif
                            <span class="tag status-{{ $f->status }}">{{ $f->statusLabel() }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@endsection
