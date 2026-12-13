<?php

return [
    'legacy_owner_email' => env('FORMPILOT_LEGACY_OWNER_EMAIL'),

    /*
     * Tâches planifiées appelées par HTTP (copie Vercel, où aucun cron ne lance schedule:run).
     * POST /_planificateur/pilot/{tâche} avec « Authorization: Bearer <CRON_SECRET> ».
     * Sans CRON_SECRET (PlanetHoster), la route répond 404. Pas de sauvegarde : elle ne concerne que SQLite.
     */
    'planificateur' => [
        'secret' => env('CRON_SECRET') ?: null,
        'taches' => [
            'horaire' => ['formpilot:importer-agendas', 'formpilot:lire-journal-compte'],
        ],
    ],

    // Pause méridienne par défaut (réglable dans le profil de l'entreprise), déduite des
    // créneaux qui l'englobent : une journée 9h-17h compte 7 h.
    'lunch_break' => [
        'start' => env('LUNCH_BREAK_START', '12:00'),
        'end' => env('LUNCH_BREAK_END', '13:00'),
    ],

    /* Éditeur et hébergeur (mentions légales et politique de confidentialité, mêmes valeurs que Form'Studio). */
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
        // Lieu où les données sont stockées (offre N0C, centre de données de Paris).
        'data_location' => 'en France (centre de données de Paris)',
    ],

    /*
    | Sauvegarde quotidienne de la base SQLite (commande formpilot:sauvegarder, planifiée à 3 h 30).
    | Le dossier est hors de l'application, pour ne jamais être touché par un déploiement.
    */
    'backup' => [
        'dir' => env('BACKUP_DIR', (getenv('HOME') ?: dirname(base_path())).'/backups/formpilot'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
        'time' => env('BACKUP_TIME', '03:30'),
    ],
];
