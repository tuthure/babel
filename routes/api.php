<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Reseau\IdentiteController;
use App\Http\Controllers\Api\Reseau\PageController;
use Illuminate\Http\Request;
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
});

/*
|--------------------------------------------------------------------------
| Porte Application (/api/v1/app/...)
|--------------------------------------------------------------------------
*/

Route::prefix('app')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum');
});
