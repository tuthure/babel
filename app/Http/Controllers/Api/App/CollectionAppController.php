<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class CollectionAppController extends Controller
{
    /**
     * M4 : Lister mes collections (route GET /app/moi/collections).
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

        $query = $user->collections();
        $total = $query->count();

        $elements = $query->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get()
            ->map(fn (Collection $col): array => [
                'id' => (string) $col->id,
                'nom' => $col->nom,
                'description' => $col->description ?? '',
                'est_publique' => (bool) $col->est_publique,
                'masquee' => (bool) ($col->masque_le !== null),
                'nombre_pages' => (int) $col->pages()->count(),
                'cree_le' => $col->created_at->toIso8601String(),
                'maj_le' => $col->updated_at->toIso8601String(),
            ])->values()->all();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * M4 : Créer une collection (route POST /app/moi/collections).
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $nom = $request->input('nom');
        if (!is_string($nom) || trim($nom) === '' || mb_strlen($nom) > 100) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'nom',
                        'message' => 'Le nom de la collection est requis et ne peut pas dépasser 100 caractères.',
                    ],
                ],
            ], 422);
        }

        $description = $request->input('description', '');
        if ($description !== null && (!is_string($description) || mb_strlen($description) > 1000)) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'description',
                        'message' => 'La description ne peut pas dépasser 1000 caractères.',
                    ],
                ],
            ], 422);
        }

        $collection = Collection::create([
            'utilisateur_id' => $user->id,
            'nom' => $nom,
            'description' => $description ?? '',
            'est_publique' => (bool) $request->input('est_publique', false),
        ]);

        return response()->json($this->formatterCollection($collection), 201);
    }

    /**
     * M4 : Lire une de mes collections (route GET /app/moi/collections/{id}).
     */
    public function show(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Collection|null $collection */
        $collection = Collection::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($collection === null) {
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

        return response()->json($this->formatterCollection($collection));
    }

    /**
     * M4, M5 : Modifier une collection (route PATCH /app/moi/collections/{id}).
     */
    public function update(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Collection|null $collection */
        $collection = Collection::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($collection === null) {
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

        $updates = [];

        if ($request->has('nom')) {
            $nom = $request->input('nom');
            if (!is_string($nom) || trim($nom) === '' || mb_strlen($nom) > 100) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'nom',
                            'message' => 'Le nom ne peut pas être vide ni dépasser 100 caractères.',
                        ],
                    ],
                ], 422);
            }
            $updates['nom'] = $nom;
        }

        if ($request->has('description')) {
            $desc = $request->input('description');
            if ($desc !== null && (!is_string($desc) || mb_strlen($desc) > 1000)) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'description',
                            'message' => 'La description ne peut pas dépasser 1000 caractères.',
                        ],
                    ],
                ], 422);
            }
            $updates['description'] = $desc ?? '';
        }

        if ($request->has('est_publique')) {
            $updates['est_publique'] = (bool) $request->input('est_publique');
        }

        if ($updates !== []) {
            $collection->update($updates);
            $collection->touch();
        }

        return response()->json($this->formatterCollection($collection));
    }

    /**
     * M4 : Supprimer une collection (route DELETE /app/moi/collections/{id}).
     */
    public function destroy(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Collection|null $collection */
        $collection = Collection::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($collection === null) {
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

        $collection->delete();

        return response()->noContent();
    }

    /**
     * M4, M13 : Ranger une page dans une collection (route POST /app/moi/collections/{id}/pages).
     */
    public function ajouterPage(Request $request, string $id, Moteur $moteur): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Collection|null $collection */
        $collection = Collection::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($collection === null) {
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

        $adresseModel = Adresse::trouverOuCreer($adresseStr, $targetBiblio);

        // Si la collection est publique, vérifier si la page contient un texte banni
        if ($collection->est_publique && $targetBiblio->id === $locale->id && $adresseModel->texte_banni_id === null) {
            $texte = $moteur->lire($adresseStr);
            $textesAppliques = TexteBanni::where('statut', 'applique')->get();
            foreach ($textesAppliques as $tb) {
                if (str_contains($texte, $tb->texte)) {
                    $adresseModel->update(['texte_banni_id' => $tb->id]);
                    break;
                }
            }
        }

        $nbPages = $collection->pages()->count();

        // Gestion de la position d'insertion
        if ($request->has('position')) {
            $pos = $request->input('position');
            if (!is_numeric($pos) || (int) $pos < 1 || (int) $pos > $nbPages + 1) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'position',
                            'message' => "La position doit être comprise entre 1 et " . ($nbPages + 1) . ".",
                        ],
                    ],
                ], 422);
            }
            $position = (int) $pos;

            // Décaler les pages suivantes en ordre décroissant pour éviter les collisions UNIQUE
            $pagesADecaler = CollectionPage::where('collection_id', $collection->id)
                ->where('position', '>=', $position)
                ->orderByDesc('position')
                ->get();

            foreach ($pagesADecaler as $p) {
                CollectionPage::where('collection_id', $collection->id)
                    ->where('position', $p->position)
                    ->update(['position' => $p->position + 1]);
            }
        } else {
            $position = $nbPages + 1;
        }

        CollectionPage::create([
            'collection_id' => $collection->id,
            'position' => $position,
            'adresse_id' => $adresseModel->id,
        ]);

        $collection->touch();

        return response()->json($this->formatterCollection($collection));
    }

    /**
     * M4 : Réordonner les pages d'une collection (route PUT /app/moi/collections/{id}/pages).
     */
    public function ordonnerPages(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Collection|null $collection */
        $collection = Collection::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($collection === null) {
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

        $pagesInput = $request->input('pages');
        if (!is_array($pagesInput)) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'pages',
                        'message' => 'Le champ pages doit être un tableau.',
                    ],
                ],
            ], 422);
        }

        // Valider toutes les adresses amont
        foreach ($pagesInput as $p) {
            $adresse = $p['adresse'] ?? null;
            if (!is_string($adresse) || $adresse === '') {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'adresse',
                            'message' => 'Adresse invalide.',
                        ],
                    ],
                ], 422);
            }
            AdresseMoteur::analyser($adresse);
        }

        $locale = Bibliotheque::locale();

        DB::transaction(function () use ($collection, $pagesInput, $locale) {
            CollectionPage::where('collection_id', $collection->id)->delete();

            $pos = 1;
            foreach ($pagesInput as $p) {
                $targetIdentifiant = $p['bibliotheque'] ?? null;
                $targetBiblio = ($targetIdentifiant !== null && $targetIdentifiant !== $locale->identifiant)
                    ? Bibliotheque::where('identifiant', $targetIdentifiant)->first() ?? $locale
                    : $locale;

                $adresseModel = Adresse::trouverOuCreer($p['adresse'], $targetBiblio);

                CollectionPage::create([
                    'collection_id' => $collection->id,
                    'position' => $pos++,
                    'adresse_id' => $adresseModel->id,
                ]);
            }
        });

        $collection->touch();

        return response()->json($this->formatterCollection($collection));
    }

    /**
     * M4 : Retirer une page d'une collection (route DELETE /app/moi/collections/{id}/pages/{position}).
     */
    public function retirerPage(Request $request, string $id, string $position): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Collection|null $collection */
        $collection = Collection::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($collection === null) {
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

        if (!is_numeric($position) || (int) $position < 1) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'position',
                        'message' => "Position introuvable.",
                    ],
                ],
            ], 404);
        }

        $posInt = (int) $position;

        /** @var CollectionPage|null $page */
        $page = CollectionPage::where('collection_id', $collection->id)
            ->where('position', $posInt)
            ->first();

        if ($page === null) {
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

        // Suppression explicite par clé composite
        CollectionPage::where('collection_id', $collection->id)
            ->where('position', $posInt)
            ->delete();

        // Réindexer les pages suivantes en ordre croissant pour éviter les collisions UNIQUE
        $pagesADecaler = CollectionPage::where('collection_id', $collection->id)
            ->where('position', '>', $posInt)
            ->orderBy('position', 'asc')
            ->get();

        foreach ($pagesADecaler as $p) {
            CollectionPage::where('collection_id', $collection->id)
                ->where('position', $p->position)
                ->update(['position' => $p->position - 1]);
        }

        $collection->touch();

        return response()->json($this->formatterCollection($collection));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatterCollection(Collection $collection): array
    {
        $locale = Bibliotheque::locale();

        $pages = $collection->pages()
            ->with('adresse.bibliotheque')
            ->orderBy('position')
            ->get()
            ->map(fn (CollectionPage $cp): array => [
                'position' => (int) $cp->position,
                'bibliotheque' => $cp->adresse->bibliotheque->identifiant,
                'adresse' => $cp->adresse->canonique(),
                'masquee' => (bool) ($cp->adresse->texte_banni_id !== null),
                'a_convertir' => (bool) ($cp->adresse->bibliotheque_id !== $locale->id),
            ])->values()->all();

        return [
            'id' => (string) $collection->id,
            'nom' => $collection->nom,
            'description' => $collection->description ?? '',
            'est_publique' => (bool) $collection->est_publique,
            'masquee' => (bool) ($collection->masque_le !== null),
            'nombre_pages' => count($pages),
            'cree_le' => $collection->created_at->toIso8601String(),
            'maj_le' => $collection->updated_at->toIso8601String(),
            'pages' => $pages,
        ];
    }
}
