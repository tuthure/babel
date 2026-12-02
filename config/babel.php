<?php

declare(strict_types=1);

return [
    'identifiant' => env('BABEL_IDENTIFIANT', 'locale'),
    'nom' => env('BABEL_NOM', 'Ma Bibliothèque'),
    'description' => env('BABEL_DESCRIPTION', ''),
    'contrat' => env('BABEL_CONTRAT', '1.1.0'),
    'application_web' => env('BABEL_APP_WEB', 'http://localhost:4200'),
    'network_token' => env('BABEL_JETON_RESEAU') ?: env('BABEL_NETWORK_TOKEN', ''),
    'annuaire' => env('BABEL_ANNUAIRE', 'https://web-mmi2.iutbeziers.fr/~damien.marill/babel'),
    'secret_annonce' => env('BABEL_SECRET_ANNONCE', ''),
];
