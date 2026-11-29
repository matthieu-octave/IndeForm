<?php

/*
| Modules de la suite Indé’Form, dans l’ordre du sélecteur de modules.
| « compte » est le portail : c’est lui qu’ouvre « Retour au portail ».
| Les URL peuvent être surchargées par variables d’environnement (tests, préproduction).
| Pour ajouter un module : une entrée ici, rien d’autre à changer dans les applications.
*/
return [
    'modules' => [
        'compte' => [
            'name' => 'Indé’Form',
            'label' => 'Portail Indé’Form',
            'initials' => ['i', 'F'],
            'url' => env('INDEFORM_COMPTE_URL', 'https://compte-indeform.mowd.fr'),
            'tagline' => 'Votre compte et vos modules',
            'available' => true,
        ],
        'pilot' => [
            'name' => 'Form’Pilot',
            'initials' => ['F', 'P'],
            'url' => env('INDEFORM_PILOT_URL', 'https://pilot-indeform.mowd.fr'),
            'tagline' => 'Missions, planning et facturation',
            'available' => true,
        ],
        'studio' => [
            'name' => 'Form’Studio',
            'initials' => ['F', 'S'],
            'url' => env('INDEFORM_STUDIO_URL', 'https://studio-indeform.mowd.fr'),
            'tagline' => 'Préparation des formations',
            'available' => true,
            // Module encore en préversion : le portail affiche « Preview » au lieu de « Actif ».
            'preview' => true,
        ],
        'stats' => [
            'name' => 'Form’Stats',
            'initials' => ['F', 'St'],
            'url' => env('INDEFORM_STATS_URL'),
            'tagline' => 'Chiffre d’affaires et URSSAF',
            'available' => false,
        ],
        'quali' => [
            'name' => 'Form’Quali',
            'initials' => ['F', 'Q'],
            'url' => env('INDEFORM_QUALI_URL'),
            'tagline' => 'Émargement et Qualiopi',
            'available' => false,
        ],
        'connect' => [
            'name' => 'Form’Connect',
            'initials' => ['F', 'C'],
            'url' => env('INDEFORM_CONNECT_URL'),
            'tagline' => 'Agendas et outils externes',
            'available' => false,
        ],
    ],
];
