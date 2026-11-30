<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use App\Notifications\FeedbackAnswered;
use App\Support\Mailing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Retour de la bêta (bug, suggestion, question) envoyé par un utilisateur, suivi d'un fil d'échanges
 * avec l'administrateur. Le statut est visible par l'utilisateur.
 */
class Feedback extends Model
{
    use HasPublicUuid;

    protected $table = 'feedback';

    protected $guarded = ['id', 'uuid'];

    protected $hidden = ['id', 'user_id', 'screenshot_path'];

    public const KINDS = ['bug' => 'Bug', 'idea' => 'Suggestion', 'question' => 'Question'];

    public const MODULES = ['pilot' => 'Form’Pilot', 'studio' => 'Form’Studio', 'compte' => 'Compte Indé’Form'];

    public const SEVERITIES = ['blocking' => 'Bloquant', 'major' => 'Gênant', 'minor' => 'Mineur'];

    /** Explication montrée dans le formulaire. */
    public const SEVERITY_HELP = [
        'blocking' => 'je ne peux pas continuer mon travail',
        'major' => 'je peux contourner, mais c’est pénible',
        'minor' => 'détail, faute, affichage, idée sans urgence',
    ];

    public const FREQUENCIES = ['always' => 'À chaque fois', 'sometimes' => 'Parfois', 'once' => 'Une seule fois'];

    public const STATUSES = ['new' => 'Envoyé', 'acknowledged' => 'Pris en compte', 'handled' => 'Traité', 'resolved' => 'Résolu'];

    /** Explication montrée à l'utilisateur. */
    public const STATUS_HELP = [
        'new' => 'Votre message est arrivé, il n’a pas encore été lu.',
        'acknowledged' => 'Votre message a été lu et noté.',
        'handled' => 'Une correction ou une réponse a été apportée.',
        'resolved' => 'Le sujet est clos.',
    ];

    protected function casts(): array
    {
        return [
            'unread_by_admin' => 'boolean',
            'unread_by_user' => 'boolean',
            'last_activity_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FeedbackMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Message complémentaire de l'utilisateur : l'administrateur le verra comme non lu. */
    public function addUserMessage(User $user, string $body): FeedbackMessage
    {
        return DB::transaction(function () use ($user, $body) {
            $message = $this->messages()->create(['user_id' => $user->id, 'from_admin' => false, 'type' => 'message', 'body' => $body, 'created_at' => now()]);
            $this->forceFill(['unread_by_admin' => true, 'last_activity_at' => now()])->save();

            return $message;
        });
    }

    /**
     * Réponse de l'administrateur et/ou changement de statut. Les deux apparaissent dans le fil de l'utilisateur.
     * Une réponse écrite est aussi envoyée par e-mail (un changement de statut seul ne l'est pas).
     *
     * @return bool|null true : e-mail envoyé, false : refusé par le serveur d'e-mail, null : pas d'e-mail à envoyer.
     */
    public function answer(User $admin, ?string $body, ?string $status = null): ?bool
    {
        $body = trim((string) $body);
        $status = $status !== null && $status !== $this->status && isset(self::STATUSES[$status]) ? $status : null;

        if ($body === '' && $status === null) {
            return null;
        }

        DB::transaction(function () use ($admin, $body, $status) {
            if ($body !== '') {
                $this->messages()->create(['user_id' => $admin->id, 'from_admin' => true, 'type' => 'message', 'body' => $body, 'created_at' => now()]);
            }
            if ($status !== null) {
                $this->messages()->create(['user_id' => $admin->id, 'from_admin' => true, 'type' => 'status', 'body' => $status, 'created_at' => now()]);
                $this->status = $status;
            }
            $this->forceFill(['unread_by_user' => true, 'unread_by_admin' => false, 'last_activity_at' => now()])->save();
        });

        if ($body === '' || ! $this->user || $this->user->trashed()) {
            return null;
        }

        return Mailing::attempt(fn () => $this->user->notify(new FeedbackAnswered($this, $body)));
    }
}
