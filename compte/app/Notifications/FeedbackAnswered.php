<?php

namespace App\Notifications;

use App\Models\Feedback;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Prévient l'utilisateur qu'une réponse a été écrite sur l'un de ses retours de la bêta. */
class FeedbackAnswered extends Notification
{
    public function __construct(private Feedback $feedback, private string $body) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Réponse à votre retour : '.Str::limit($this->feedback->subject, 60))
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Vous avez une réponse au sujet de « '.$this->feedback->subject.' » (statut : '.$this->feedback->statusLabel().').')
            ->line(Str::limit($this->body, 600))
            ->action('Voir l’échange et répondre', route('feedback.show', $this->feedback))
            ->line('Merci pour votre aide pendant la bêta.')
            ->salutation('Matthieu, pour l’équipe Indé’Form');
    }
}
