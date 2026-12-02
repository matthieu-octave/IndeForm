@php
    $feedback = $getRecord();
    $messages = $feedback->messages()->with('author')->get();
@endphp
<div style="display:flex;flex-direction:column;gap:12px">
    @if ($feedback->screenshot_path)
        <a href="{{ route('feedback.screenshot', $feedback) }}" target="_blank" style="display:block;max-width:640px">
            <img src="{{ route('feedback.screenshot', $feedback) }}" alt="Capture d’écran jointe" style="max-width:100%;height:auto;border:1px solid var(--line);border-radius:8px">
        </a>
    @endif
    @forelse ($messages as $m)
        @if ($m->isStatusChange())
            <div style="text-align:center;font-size:13px;color:var(--muted)">
                Statut passé à <strong>{{ \App\Models\Feedback::STATUSES[$m->body] ?? $m->body }}</strong> · {{ $m->created_at->format('d/m/Y H:i') }}
            </div>
        @else
            <div style="border:1px solid var(--line);border-radius:10px;padding:10px 14px;{{ $m->from_admin ? 'border-left:4px solid var(--green);margin-left:10%' : 'background:rgba(127,127,127,.06);margin-right:10%' }}">
                <div style="font-size:13px"><strong>{{ $m->from_admin ? 'Vous (équipe Indé’Form)' : ($m->author?->name ?? 'Utilisateur') }}</strong>
                    <span style="color:var(--muted)">· {{ $m->created_at->format('d/m/Y H:i') }}</span></div>
                <div style="white-space:pre-line;margin-top:4px;overflow-wrap:anywhere">{{ $m->body }}</div>
            </div>
        @endif
    @empty
        <p style="color:var(--muted);font-size:14px">Pas encore d’échange. Utilisez « Répondre / changer le statut » en haut de la page.</p>
    @endforelse
</div>
