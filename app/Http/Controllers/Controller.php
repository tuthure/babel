<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Bibliotheque;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * Retourne une réponse d'erreur JSON conforme au contrat OpenAPI.
     */
    protected function erreur(string $code, ?string $champ, string $message, int $statut = 422): JsonResponse
    {
        return response()->json([
            'erreurs' => [
                [
                    'code' => $code,
                    'champ' => $champ,
                    'message' => $message,
                ],
            ],
        ], $statut);
    }

    /**
     * Retourne une erreur 404 standard (anti-énumération).
     */
    protected function introuvable(?string $champ = null, string $message = "Cette ressource n'existe pas ou n'est pas visible."): JsonResponse
    {
        return $this->erreur('ERR_NOT_FOUND', $champ, $message, 404);
    }

    /**
     * Résout une bibliothèque cible par son identifiant (ou la bibliothèque locale si absent).
     */
    protected function resoudreBibliothequeCible(?string $identifiant, Bibliotheque $locale): Bibliotheque|JsonResponse
    {
        if ($identifiant === null || $identifiant === '' || $identifiant === $locale->identifiant) {
            return $locale;
        }

        $cible = Bibliotheque::where('identifiant', $identifiant)->first();
        if ($cible === null) {
            return $this->erreur(
                'ERR_UNKNOWN_LIBRARY',
                'bibliotheque',
                'Cette bibliothèque ne fait pas partie du réseau.',
                404,
            );
        }

        return $cible;
    }
}
