<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation à choisir son mot de passe, envoyée quand Matthieu crée un compte dans la console. */
class InviteUser extends Notification
{
    public function __construct(private string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject('Votre accès à Indé’Form')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Un compte Indé’Form vient d’être créé pour vous. Il vous donne accès aux modules de la solution des formateurs indépendants.')
            ->action('Choisir mon mot de passe', $url)
            ->line('Ce lien est valable '.config('compte.invitation_days').' jours. Votre identifiant est votre adresse e-mail : '.$notifiable->email.'.')
            ->salutation('Matthieu, pour l’équipe Indé’Form');
    }
}
