<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MarquePageController extends Controller
{
    /**
     * M3, M13 : Lister mes marque-pages (route GET /app/moi/marque-pages).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Validation lot
        if ($request->has('lot')) {
            $lotBrut = $request->input('lot');
            if (!is_numeric($lotBrut) || (int) $lotBrut < 1 || (int) $lotBrut != $lotBrut) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'lot',
                            'message' => 'Le numéro du lot doit être supérieur ou égal à 1.',
                        ],
                    ],
                ], 422);
            }
        }
        $lot = max(1, (int) $request->input('lot', 1));

        // Validation taille
        if ($request->has('taille')) {
            $tailleBrut = $request->input('taille');
            if (!is_numeric($tailleBrut) || (int) $tailleBrut < 1 || (int) $tailleBrut > 50 || (int) $tailleBrut != $tailleBrut) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'taille',
                            'message' => 'La taille doit être comprise entre 1 et 50.',
                        ],
                    ],
                ], 422);
            }
        }
        $taille = max(1, min(50, (int) $request->input('taille', 20)));

        $locale = Bibliotheque::locale();
        $query = $user->marquePages()->with('adresse.bibliotheque');

        // Filtre par bibliothèque
        if ($request->has('bibliotheque') && $request->input('bibliotheque') !== '') {
            $identifiant = (string) $request->input('bibliotheque');
            $query->whereHas('adresse.bibliotheque', function ($q) use ($identifiant) {
                $q->where('identifiant', $identifiant);
            });
        }

        // Filtre par livre (règle 3 : empreinte_livre)
        if ($request->has('livre') && $request->input('livre') !== '') {
            $livre = (string) $request->input('livre');
            $empreinteLivre = hash('sha256', $livre);
            $query->whereHas('adresse', function ($q) use ($empreinteLivre) {
                $q->where('empreinte_livre', $empreinteLivre);
            });
        }

        $total = $query->count();
        $elements = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get()
            ->map(function (MarquePage $mp) use ($locale): array {
                return [
                    'id' => (string) $mp->id,
                    'bibliotheque' => $mp->adresse->bibliotheque->identifiant,
                    'adresse' => $mp->adresse->canonique(),
                    'titre' => $mp->titre,
                    'a_convertir' => (bool) ($mp->adresse->bibliotheque_id !== $locale->id),
                    'cree_le' => $mp->created_at->toIso8601String(),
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
     * M2, M13 : Garder une page en marque-page (route POST /app/moi/marque-pages).
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $adresseStr = $request->input('adresse');
        if (!is_string($adresseStr) || $adresseStr === '') {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'adresse',
                        'message' => 'L\'adresse est obligatoire.',
                    ],
                ],
            ], 422);
        }

        // Contrôle de l'adresse par le moteur (F5)
        AdresseMoteur::analyser($adresseStr);

        $locale = Bibliotheque::locale();
        $targetIdentifiant = $request->input('bibliotheque');

        if ($targetIdentifiant !== null && $targetIdentifiant !== $locale->identifiant) {
            $targetBiblio = Bibliotheque::where('identifiant', $targetIdentifiant)->first();
            if ($targetBiblio === null) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_UNKNOWN_LIBRARY',
                            'champ' => 'bibliotheque',
                            'message' => 'Cette bibliothèque ne fait pas partie du réseau.',
                        ],
                    ],
                ], 404);
            }
        } else {
            $targetBiblio = $locale;
        }

        // Titre facultatif, max 100 caractères
        $titre = $request->input('titre');
        if ($titre !== null) {
            if (!is_string($titre) || mb_strlen($titre) > 100) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'titre',
                            'message' => 'Le titre ne peut pas dépasser 100 caractères.',
                        ],
                    ],
                ], 422);
            }
        }

        $adresseModel = Adresse::trouverOuCreer($adresseStr, $targetBiblio);

        // Règle 7 : Une page ne se garde qu'une fois par membre
        $existe = MarquePage::where('utilisateur_id', $user->id)
            ->where('adresse_id', $adresseModel->id)
            ->exists();

        if ($existe) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_ALREADY_EXISTS',
                        'champ' => 'adresse',
                        'message' => 'Cette page est déjà dans vos marque-pages.',
                    ],
                ],
            ], 409);
        }

        $mp = MarquePage::create([
            'utilisateur_id' => $user->id,
            'adresse_id' => $adresseModel->id,
            'titre' => $titre,
        ]);

        return response()->json([
            'id' => (string) $mp->id,
            'bibliotheque' => $targetBiblio->identifiant,
            'adresse' => $adresseModel->canonique(),
            'titre' => $mp->titre,
            'a_convertir' => (bool) ($targetBiblio->id !== $locale->id),
            'cree_le' => $mp->created_at->toIso8601String(),
        ], 201);
    }

    /**
     * M3 : Renommer un marque-page (route PATCH /app/moi/marque-pages/{id}).
     */
    public function update(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var MarquePage|null $mp */
        $mp = MarquePage::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->with('adresse.bibliotheque')
            ->first();

        if ($mp === null) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => null,
                        'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                    ],
                ],
            ], 404);
        }

        $titre = $request->input('titre');
        if ($titre !== null) {
            if (!is_string($titre) || mb_strlen($titre) > 100) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'titre',
                            'message' => 'Le titre ne peut pas dépasser 100 caractères.',
                        ],
                    ],
                ], 422);
            }
        }

        $mp->update(['titre' => $titre]);
        $locale = Bibliotheque::locale();

        return response()->json([
            'id' => (string) $mp->id,
            'bibliotheque' => $mp->adresse->bibliotheque->identifiant,
            'adresse' => $mp->adresse->canonique(),
            'titre' => $mp->titre,
            'a_convertir' => (bool) ($mp->adresse->bibliotheque_id !== $locale->id),
            'cree_le' => $mp->created_at->toIso8601String(),
        ]);
    }

    /**
     * M3 : Retirer un marque-page (route DELETE /app/moi/marque-pages/{id}).
     */
    public function destroy(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var MarquePage|null $mp */
        $mp = MarquePage::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($mp === null) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => null,
                        'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                    ],
                ],
            ], 404);
        }

        $mp->delete();

        return response()->noContent();
    }
}
