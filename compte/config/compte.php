<?php

return [
    /*
    | Inscription publique. Fermée par défaut pendant la bêta restreinte.
    | - REGISTRATION_OPEN=true : tout le monde peut créer un compte.
    | - REGISTRATION_INVITE_CODE=... : l'inscription reste possible avec ce code d'invitation.
    | Les comptes peuvent aussi être créés en SSH : php artisan compte:create-user
    */
    'registration_open' => (bool) env('REGISTRATION_OPEN', false),
    'invite_code' => env('REGISTRATION_INVITE_CODE') ?: null,

    /* Éditeur du service (mentions légales et politique de confidentialité). */
    'publisher' => [
        'name' => 'Matthieu Octave',
        'trade_name' => 'MO Web Dev',
        'status' => 'Entrepreneur individuel (micro-entreprise)',
        'siret' => '799 232 715 00026',
        'address' => '19 place Jeanne d’Arc, 57175 Gandrange, France',
        'email' => 'contact@mowd.fr',
        'director' => 'Matthieu Octave',
    ],

    'host' => [
        'name' => 'PlanetHoster inc.',
        'address' => '4416 Louis-B.-Mayer, Laval (Québec) H7P 0G1, Canada',
        'phone' => '+33 1 76 60 41 43',
        'website' => 'https://www.planethoster.com',
        'data_location' => 'en France (centre de données de Paris)',
    ],

    /* Durée de conservation des sauvegardes de la base (jours), voir backup.sh. */
    'backup_days' => 14,
    'backup_dir' => env('BACKUP_DIR', (getenv('HOME') ?: '/tmp').'/backups/compte'),

    /*
    | Tâches planifiées appelées par HTTP (copie Vercel, où aucun cron ne lance schedule:run).
    | POST /_planificateur/compte/{tâche} avec « Authorization: Bearer <CRON_SECRET> ».
    | Sans CRON_SECRET (PlanetHoster), la route répond 404.
    */
    'planificateur' => [
        'secret' => env('CRON_SECRET') ?: null,
        'taches' => [
            'quotidien' => ['compte:purger-journaux', 'compte:expirer-acces'],
        ],
    ],

    /*
    | Disque des captures d'écran jointes aux retours. « local » sur PlanetHoster ; « s3 » sur la copie
    | Vercel, dont le disque est effacé à chaque démarrage (Supabase Storage, voir docs/deploiement-supabase.md).
    */
    'feedback_disk' => env('FEEDBACK_DISK', 'local'),

    /* Adresse prévenue à chaque nouveau retour de la bêta (par défaut : adresse de contact de l'éditeur). */
    'feedback_email' => env('FEEDBACK_EMAIL') ?: null,

    /* Durée de validité d'une invitation (console d'administration), en jours. */
    'invitation_days' => 7,
];
