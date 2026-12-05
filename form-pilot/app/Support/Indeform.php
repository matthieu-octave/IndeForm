<?php

namespace App\Support;

use Mowd\IndeformSso\Indeform as BaseIndeform;

/** Client du Compte Indé'Form : voir shared/indeform-sso (réglages dans config/indeform.php). */
class Indeform extends BaseIndeform
{
    /** Formulaire de retour de la bêta (messagerie du Compte), avec la page en cours pour le diagnostic. */
    public static function feedbackUrl(?string $page = null): string
    {
        return self::accountUrl('retours/nouveau').'?'.http_build_query(array_filter(['module' => 'pilot', 'page' => $page]));
    }
}
