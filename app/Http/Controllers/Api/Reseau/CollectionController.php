<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CollectionController extends Controller
{
    /**
     * B3 : Lister les collections publiques par lots (route GET /collections).
     */
    public function index(Request $request): JsonResponse
    {
        // Validation stricte des paramètres de découpage en lots (Règle 9 du contrat)
        if ($request->has('lot')) {
            $lotBrut = $request->input('lot');
            if (! is_numeric($lotBrut) || (int) $lotBrut < 1 || (int) $lotBrut != $lotBrut) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'lot',
                        'message' => 'Le lot doit être supérieur ou égal à 1.',
                    ]],
                ], 422);
            }
        }

        if ($request->has('taille')) {
            $tailleBrut = $request->input('taille');
            if (! is_numeric($tailleBrut) || (int) $tailleBrut < 1 || (int) $tailleBrut > 50 || (int) $tailleBrut != $tailleBrut) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'taille',
                        'message' => 'La taille doit être comprise entre 1 et 50.',
                    ]],
                ], 422);
            }
        }

        $lot = max(1, (int) $request->input('lot', 1));
        $taille = max(1, min(50, (int) $request->input('taille', 20)));

        $query = Collection::query()
            ->where('est_publique', true)
            ->whereNull('masque_le')
            ->orderByDesc('updated_at');

        $total = $query->count();
        $collections = $query->skip(($lot - 1) * $taille)->take($taille)->get();

        $elements = $collections->map(function (Collection $collection): array {
            // Nombre de pages visibles (pages sans texte banni appliqué)
            $nbPages = $collection->pages()
                ->whereHas('adresse', fn ($q) => $q->whereNull('texte_banni_id'))
                ->count();

            return [
                'id' => (string) $collection->id,
                'nom' => $collection->nom,
                'description' => $collection->description ?? '',
                'nombre_pages' => $nbPages,
                'maj_le' => $collection->updated_at->toIso8601String(),
            ];
        })->values()->all();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * B3 : Lire une collection publique avec ses pages (route GET /collections/{id}).
     */
    public function show(string $id): JsonResponse
    {
        $collection = Collection::with(['pages.adresse.bibliotheque'])->find($id);

        if ($collection === null || ! $collection->estVisiblePubliquement()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'id',
                    'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                ]],
            ], 404);
        }

        // Règle du contrat : une page marquée par un texte banni est retirée, les autres gardent leur position
        $pagesVisibles = [];
        foreach ($collection->pages as $pageCol) {
            $adresse = $pageCol->adresse;
            if ($adresse === null || $adresse->estBannie()) {
                continue;
            }

            $pagesVisibles[] = [
                'position' => (int) $pageCol->position,
                'bibliotheque' => $adresse->bibliotheque->identifiant,
                'adresse' => $adresse->canonique(),
            ];
        }

        return response()->json([
            'id' => (string) $collection->id,
            'nom' => $collection->nom,
            'description' => $collection->description ?? '',
            'nombre_pages' => count($pagesVisibles),
            'maj_le' => $collection->updated_at->toIso8601String(),
            'pages' => $pagesVisibles,
        ]);
    }
}
