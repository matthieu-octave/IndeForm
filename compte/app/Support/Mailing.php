<?php

namespace App\Support;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Envoi d'e-mail tolérant : un refus du serveur SMTP (destinataire inconnu, boîte pleine, serveur injoignable)
 * est journalisé au lieu de produire une page d'erreur 500. Renvoie false si l'envoi a échoué.
 */
class Mailing
{
    public static function attempt(callable $send): bool
    {
        try {
            $send();

            return true;
        } catch (TransportExceptionInterface $e) {
            report($e);

            return false;
        }
    }
}
