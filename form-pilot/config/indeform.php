<?php

return [
    /*
    | Mode de connexion :
    | - local    : connexion par mot de passe propre à Form'Pilot (ancien fonctionnement, retour arrière) ;
    | - indeform : connexion unique par le Compte Indé'Form (OAuth 2 + PKCE).
    */
    'auth_mode' => env('AUTH_MODE', 'local'),

    'url' => rtrim((string) env('INDEFORM_URL', 'https://compte-indeform.mowd.fr'), '/'),
    /*
    | Adresse du Compte pour les appels de serveur à serveur (jetons, /api/v1/me, /api/v1/events).
    | Vide : on passe par l'adresse publique ci-dessus. Sur Vercel, la liaison de service la renseigne.
    */
    'internal_url' => rtrim((string) env('INDEFORM_INTERNAL_URL', ''), '/'),
    'client_id' => env('INDEFORM_CLIENT_ID'),
    'client_secret' => env('INDEFORM_CLIENT_SECRET'),
    'redirect_uri' => env('INDEFORM_REDIRECT_URI', 'https://pilot-indeform.mowd.fr/auth/indeform/callback'),
    'module_code' => 'pilot',
    'scopes' => 'profile',

    /* Délai maximal (minutes) avant de revérifier la session et les droits auprès du Compte. */
    'check_minutes' => 15,

    /* Délai des appels HTTP sortants (secondes) : court, l'hébergement n'a pas de file d'attente. */
    'timeout' => 8,
];
