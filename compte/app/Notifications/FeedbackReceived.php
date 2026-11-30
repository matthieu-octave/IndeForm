<?php

namespace App\Notifications;

use App\Models\Feedback;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Prévient l'administrateur (adresse de contact) d'un nouveau retour de la bêta. */
class FeedbackReceived extends Notification
{
    public function __construct(private Feedback $feedback) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $f = $this->feedback;

        return (new MailMessage)
            ->subject('['.Feedback::SEVERITIES[$f->severity].'] '.Feedback::KINDS[$f->kind].' '.Feedback::MODULES[$f->module].' : '.$f->subject)
            ->greeting('Nouveau retour de la bêta')
            ->line('De : '.$f->user->name.' ('.$f->user->email.')')
            ->line($f->description)
            ->action('Ouvrir dans la console', url('/admin/retours/'.$f->uuid))
            ->salutation(' ');
    }
}
