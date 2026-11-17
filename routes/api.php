<?php

declare(strict_types=1);

use App\Http\Controllers\Api\App\AnnotationController;
use App\Http\Controllers\Api\App\AuthController;
use App\Http\Controllers\Api\App\BibliothequeAppController;
use App\Http\Controllers\Api\App\CollectionAppController;
use App\Http\Controllers\Api\App\ExportImportController;
use App\Http\Controllers\Api\App\HasardController;
use App\Http\Controllers\Api\App\InfosController;
use App\Http\Controllers\Api\App\LienCourtController;
use App\Http\Controllers\Api\App\MarquePageController;
use App\Http\Controllers\Api\App\PageAppController;
use App\Http\Controllers\Api\App\ProfilController;
use App\Http\Controllers\Api\App\RechercheAppController;
use App\Http\Controllers\Api\App\RechercheReseauController;
use App\Http\Controllers\Api\App\SignalementController;
use App\Http\Controllers\Api\App\VoteController;
use App\Http\Controllers\Api\Reseau\CollectionController;
use App\Http\Controllers\Api\Reseau\IdentiteController;
use App\Http\Controllers\Api\Reseau\PageController;
use App\Http\Controllers\Api\Reseau\PagePopulaireController;
use App\Http\Controllers\Api\Reseau\TexteBanniController;
use App\Http\Middleware\ExigerJetonReseau;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Porte Réseau (/api/v1/...)
|--------------------------------------------------------------------------
| Ouverte en lecture pour le réseau de bibliothèques et le testeur.
*/

Route::middleware('throttle:api')->group(function () {
    // Identité (B6)
    Route::get('/identite', IdentiteController::class);

    // Lectures et Recherches (B1, B2)
    Route::get('/pages/{adresse}', [PageController::class, 'lire']);
    Route::post('/lectures', [PageController::class, 'lectures']);
    Route::post('/recherches', [PageController::class, 'chercher']);

    // Découverte (B3, B4)
    Route::get('/collections', [CollectionController::class, 'index']);
    Route::get('/collections/{id}', [CollectionController::class, 'show']);
    Route::get('/pages-populaires', PagePopulaireController::class);

    // Modération (B5, A6) - Réservée aux bibliothèques du réseau (jeton commun)
    Route::get('/textes-bannis', TexteBanniController::class)->middleware(ExigerJetonReseau::class);
});

/*
|--------------------------------------------------------------------------
| Porte Application (/api/v1/app/...)
|--------------------------------------------------------------------------
| Routes appelées par l'application web Angular.
*/

Route::prefix('app')->middleware('throttle:api')->group(function () {
    // Configuration & Découverte (V20, A8, V9, F7)
    Route::get('/infos', InfosController::class);
    Route::get('/hasard', HasardController::class);

    // Découverte réseau et bibliothèques (V16, V21, A9, V13)
    Route::get('/bibliotheques', [BibliothequeAppController::class, 'index']);
    Route::get('/bibliotheques/{identifiant}/collections', [BibliothequeAppController::class, 'collections']);
    Route::get('/bibliotheques/{identifiant}/collections/{id}', [BibliothequeAppController::class, 'collection']);
    Route::get('/bibliotheques/{identifiant}/pages-populaires', [BibliothequeAppController::class, 'pagesPopulaires']);

    // Recherches (V4, V5, V6, M8, V15)
    Route::post('/recherches', [RechercheAppController::class, 'chercher']);
    Route::post('/recherches-reseau', [RechercheReseauController::class, 'lancer']);
    Route::get('/recherches-reseau/{identifiant}', [RechercheReseauController::class, 'etat']);

    // Liens courts publics (V11, V12)
    Route::post('/liens-courts', [LienCourtController::class, 'store']);
    Route::get('/liens-courts/{slug}', [LienCourtController::class, 'show']);

    // Signalements (V17)
    Route::post('/signalements', [SignalementController::class, 'store']);

    // Lecture enrichie d'une page (V1, V14, V16, M3, M7, M13)
    Route::get('/pages/{adresse}', [PageAppController::class, 'lire']);

    // Authentification publique (V19, M1)
    Route::post('/auth/inscription', [AuthController::class, 'inscription']);
    Route::post('/auth/connexion', [AuthController::class, 'connexion']);

    // Espace membre authentifié (Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/deconnexion', [AuthController::class, 'deconnexion']);

        Route::get('/moi', [ProfilController::class, 'show']);
        Route::patch('/moi', [ProfilController::class, 'update']);
        Route::delete('/moi', [ProfilController::class, 'destroy']);

        // Votes (M7)
        Route::put('/pages/{adresse}/vote', [VoteController::class, 'voter']);
        Route::delete('/pages/{adresse}/vote', [VoteController::class, 'retirer']);
        Route::get('/moi/votes', [VoteController::class, 'mesVotes']);

        // Marque-pages (M2, M3, M13)
        Route::get('/moi/marque-pages', [MarquePageController::class, 'index']);
        Route::post('/moi/marque-pages', [MarquePageController::class, 'store']);
        Route::patch('/moi/marque-pages/{id}', [MarquePageController::class, 'update']);
        Route::delete('/moi/marque-pages/{id}', [MarquePageController::class, 'destroy']);

        // Collections du membre (M4, M5, M13)
        Route::get('/moi/collections', [CollectionAppController::class, 'index']);
        Route::post('/moi/collections', [CollectionAppController::class, 'store']);
        Route::get('/moi/collections/{id}', [CollectionAppController::class, 'show']);
        Route::patch('/moi/collections/{id}', [CollectionAppController::class, 'update']);
        Route::delete('/moi/collections/{id}', [CollectionAppController::class, 'destroy']);
        Route::post('/moi/collections/{id}/pages', [CollectionAppController::class, 'ajouterPage']);
        Route::put('/moi/collections/{id}/pages', [CollectionAppController::class, 'ordonnerPages']);
        Route::delete('/moi/collections/{id}/pages/{position}', [CollectionAppController::class, 'retirerPage']);

        // Annotations du membre (M6, M13)
        Route::get('/moi/annotations', [AnnotationController::class, 'index']);
        Route::post('/moi/annotations', [AnnotationController::class, 'store']);
        Route::patch('/moi/annotations/{id}', [AnnotationController::class, 'update']);
        Route::delete('/moi/annotations/{id}', [AnnotationController::class, 'destroy']);

        // Liens courts du membre (M11)
        Route::get('/moi/liens-courts', [LienCourtController::class, 'mesLiensCourts']);
        Route::delete('/moi/liens-courts/{slug}', [LienCourtController::class, 'destroy']);

        // Signalements du membre (V18)
        Route::get('/moi/signalements', [SignalementController::class, 'mesSignalements']);

        // Historique des recherches du membre (M8)
        Route::get('/moi/recherches', [RechercheAppController::class, 'historique']);
        Route::delete('/moi/recherches', [RechercheAppController::class, 'vider']);
        Route::delete('/moi/recherches/{id}', [RechercheAppController::class, 'supprimer']);

        // Données du membre : Export et Import (M11, M12)
        Route::get('/moi/export', [ExportImportController::class, 'exporter']);
        Route::post('/moi/import', [ExportImportController::class, 'importer']);
        Route::get('/moi/import', [ExportImportController::class, 'etatImport']);
    });
});
