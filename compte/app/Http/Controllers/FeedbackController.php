<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Notifications\FeedbackReceived;
use App\Support\Mailing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Retours de la bêta, côté utilisateur : formulaire guidé, liste de ses messages, fil d'échanges.
 * Les modules (Form'Pilot…) renvoient ici avec ?module=…&page=<adresse de la page en cours>.
 */
class FeedbackController extends Controller
{
    public function index(Request $request): View
    {
        $feedback = Feedback::where('user_id', $request->user()->id)
            ->orderByDesc('last_activity_at')->orderByDesc('id')
            ->get();

        return view('feedback.index', ['feedback' => $feedback]);
    }

    public function create(Request $request): View
    {
        $module = $request->query('module');
        $page = $request->query('page');

        return view('feedback.create', [
            'module' => is_string($module) && isset(Feedback::MODULES[$module]) ? $module : 'pilot',
            'page' => is_string($page) && preg_match('#^https?://#i', $page) ? mb_substr($page, 0, 2000) : '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Feedback::KINDS))],
            'module' => ['required', Rule::in(array_keys(Feedback::MODULES))],
            'severity' => ['required', Rule::in(array_keys(Feedback::SEVERITIES))],
            'frequency' => ['nullable', Rule::in(array_keys(Feedback::FREQUENCIES))],
            'subject' => ['required', 'string', 'max:150'],
            'context' => ['nullable', 'required_if:kind,bug', 'string', 'max:5000'],
            'description' => ['required', 'string', 'max:10000'],
            'expected' => ['nullable', 'string', 'max:5000'],
            'page_url' => ['nullable', 'url:http,https', 'max:2000'],
            'screenshot' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:5120'],
        ], [
            'context.required_if' => 'Pour un bug, indiquez ce que vous étiez en train de faire.',
            'screenshot.max' => 'La capture ne doit pas dépasser 5 Mo.',
        ], [
            'subject' => 'titre', 'context' => 'ce que vous faisiez', 'description' => 'description',
            'expected' => 'ce que vous attendiez', 'page_url' => 'page concernée', 'screenshot' => 'capture d’écran',
            'severity' => 'criticité',
        ]);

        $user = $request->user();
        $path = $request->file('screenshot')?->store('feedback', config('compte.feedback_disk'));

        $feedback = DB::transaction(fn () => Feedback::create([
            ...collect($data)->except('screenshot')->all(),
            'frequency' => $data['kind'] === 'bug' ? ($data['frequency'] ?? null) : null,
            'user_id' => $user->id,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
            'screenshot_path' => $path,
            'status' => 'new',
            'unread_by_admin' => true,
            'last_activity_at' => now(),
        ]));

        // Prévenir l'administrateur ; un refus du serveur d'e-mail ne bloque pas l'envoi du retour.
        $to = config('compte.feedback_email') ?: config('compte.publisher.email');
        if ($to) {
            Mailing::attempt(fn () => Notification::route('mail', $to)->notify(new FeedbackReceived($feedback)));
        }

        return redirect()->route('feedback.show', $feedback)->with('status', 'Merci ! Votre message est envoyé. Vous suivrez ici son statut et les réponses.');
    }

    public function show(Request $request, Feedback $feedback): View
    {
        $this->authorizeOwner($request, $feedback);

        if ($feedback->unread_by_user) {
            $feedback->forceFill(['unread_by_user' => false])->saveQuietly();
        }

        return view('feedback.show', ['feedback' => $feedback->load('messages.author')]);
    }

    public function reply(Request $request, Feedback $feedback): RedirectResponse
    {
        $this->authorizeOwner($request, $feedback);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000']], [], ['body' => 'message']);

        $feedback->addUserMessage($request->user(), $data['body']);

        return redirect()->route('feedback.show', $feedback)->with('status', 'Message ajouté.');
    }

    /** Capture d'écran jointe : visible par son auteur et par les administrateurs. */
    public function screenshot(Request $request, Feedback $feedback): StreamedResponse
    {
        abort_unless($feedback->user_id === $request->user()->id || $request->user()->is_admin, 404);
        abort_unless($feedback->screenshot_path && Storage::disk(config('compte.feedback_disk'))->exists($feedback->screenshot_path), 404);

        return Storage::disk(config('compte.feedback_disk'))->response($feedback->screenshot_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    private function authorizeOwner(Request $request, Feedback $feedback): void
    {
        // 404 plutôt que 403 : on ne révèle pas l'existence du retour d'un autre.
        abort_unless($feedback->user_id === $request->user()->id, 404);
    }
}
