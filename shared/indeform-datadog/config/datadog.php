<?php

// Réglages communs. Chaque application ne redéfinit que « service » dans son propre config/datadog.php.
// Rien n'est envoyé tant que DD_API_KEY (erreurs) ou DD_RUM_* (navigateur) sont vides.
return [
    'service' => 'indeform',
    'site' => env('DD_SITE', 'datadoghq.eu'),
    'env' => env('DD_ENV') ?: env('APP_ENV', 'production'),
    'version' => env('DD_VERSION') ?: null,

    // Durée de conservation annoncée dans les pages Confidentialité (à accorder avec l'offre Datadog).
    'retention_days' => 30,

    // Clé secrète : uniquement dans le .env du serveur.
    'api_key' => env('DD_API_KEY') ?: null,
    'log_level' => env('DD_LOG_LEVEL', 'error'),

    // Identifiants publics (visibles dans la page), fournis par l'application RUM « IndeForm ».
    'rum' => [
        'application_id' => env('DD_RUM_APPLICATION_ID') ?: null,
        'client_token' => env('DD_RUM_CLIENT_TOKEN') ?: null,
        'sample_rate' => (int) env('DD_RUM_SAMPLE_RATE', 100),
    ],
];
