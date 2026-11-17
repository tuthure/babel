<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

final class IdentiteController extends Controller
{
    /**
     * B6 : Connaître l'identité de la bibliothèque (route GET /identite).
     */
    public function __invoke(Moteur $moteur): JsonResponse
    {
        return response()->json([
            'identifiant' => config('babel.identifiant', 'locale'),
            'nom' => config('babel.nom', 'Bibliothèque de Babel'),
            'description' => config('babel.description', ''),
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('babel.contrat', '1.1.0'),
            'application_web' => config('babel.application_web', 'http://localhost:4200'),
        ]);
    }
}
