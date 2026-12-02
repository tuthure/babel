<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Http\Requests\LotPaginationRequest;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;

final class CollectionController extends Controller
{
    /**
     * B3 : Lister les collections publiques par lots (route GET /collections).
     */
    public function index(LotPaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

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
