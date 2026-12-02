<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class LienCourtController extends Controller
{
    /**
     * V11 : Créer un lien court (route POST /app/liens-courts).
     */
    public function store(Request $request, Moteur $moteur): JsonResponse
    {
        $cible = $request->input('cible');
        if (! is_array($cible)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'cible',
                    'message' => 'La cible est obligatoire et doit être un objet.',
                ]],
            ], 422);
        }

        $type = $cible['type'] ?? null;
        if (! is_string($type) || ! in_array($type, ['adresse', 'collection'], true)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'cible.type',
                    'message' => "Le type de cible doit être 'adresse' ou 'collection'.",
                ]],
            ], 422);
        }

        /** @var User|null $user */
        $user = $request->user('sanctum');

        $adresseModel = null;
        $collectionModel = null;
        $niveau = null;
        $bibliotheque = null;

        if ($type === 'adresse') {
            $adresseInput = $cible['adresse'] ?? null;
            if (! is_string($adresseInput) || trim($adresseInput) === '') {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'cible.adresse',
                        'message' => "L'adresse cible est obligatoire.",
                    ]],
                ], 422);
            }

            $locale = Bibliotheque::locale();
            $biblioIdentifiant = $cible['bibliotheque'] ?? null;
            $bibliotheque = ($biblioIdentifiant === null || $biblioIdentifiant === '')
                ? $locale
                : Bibliotheque::where('identifiant', $biblioIdentifiant)->first();
            if ($bibliotheque === null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'cible.bibliotheque',
                        'message' => 'La bibliothèque demandée est introuvable.',
                    ]],
                ], 404);
            }

            $estPage = str_contains($adresseInput, ':');
            $niveau = $estPage ? 'page' : 'livre';

            // Contrôle préalable de la syntaxe et des bornes
            try {
                AdresseMoteur::analyser($estPage ? $adresseInput : $adresseInput.':1');
            } catch (ErreurMoteur $e) {
                $errs = array_map(function (array $err): array {
                    $err['champ'] = 'cible.adresse';

                    return $err;
                }, $e->versTableau());
                $toutHorsLimites = collect($errs)->every(fn (array $err): bool => ($err['code'] ?? '') === 'ERR_OUT_OF_BOUNDS');

                return response()->json(['erreurs' => $errs], $toutHorsLimites ? 404 : 422);
            }

            $passage = $request->input('passage');
            if ($passage !== null) {
                if (! $estPage) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'passage',
                            'message' => "Un passage ne peut être associé qu'à une page.",
                        ]],
                    ], 422);
                }

                if (! is_string($passage) || mb_strlen($passage) > 3200) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'passage',
                            'message' => 'Le passage ne peut pas dépasser 3200 caractères.',
                        ]],
                    ], 422);
                }

                // Vérification que le passage figure bien dans la page
                $textePage = $moteur->lire($adresseInput);
                if (! str_contains($textePage, $passage)) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'passage',
                            'message' => 'Le passage ne figure pas dans la page visée.',
                        ]],
                    ], 422);
                }
            }

            $adresseModel = Adresse::trouverOuCreer($adresseInput, $bibliotheque);
        } else {
            // type === 'collection'
            $colId = $cible['id'] ?? null;
            if ($colId === null || (! is_string($colId) && ! is_int($colId))) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'cible.id',
                        'message' => "L'identifiant de la collection est obligatoire.",
                    ]],
                ], 422);
            }

            $collectionModel = Collection::find($colId);
            if ($collectionModel === null || $collectionModel->masque_le !== null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'cible.id',
                        'message' => 'Collection introuvable ou masquée.',
                    ]],
                ], 404);
            }

            if (! $collectionModel->est_publique && ($user === null || $collectionModel->utilisateur_id !== $user->id)) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'cible.id',
                        'message' => 'Cette collection est privée.',
                    ]],
                ], 404);
            }

            if ($request->input('passage') !== null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'passage',
                        'message' => "Un passage ne peut être associé qu'à une page.",
                    ]],
                ], 422);
            }
        }

        // Calcul de l'expiration
        $dureeMaxJours = (int) Reglage::lire('duree_lien_visiteur_jours', '30');
        if ($user === null) {
            // Visiteur : expiration obligatoire
            if (! $request->has('expire_le') || $request->input('expire_le') === null) {
                $expireLe = now()->addDays($dureeMaxJours);
            } else {
                try {
                    $dt = Carbon::parse($request->input('expire_le'));
                } catch (\Throwable) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'expire_le',
                            'message' => "Format de date d'expiration invalide.",
                        ]],
                    ], 422);
                }

                if ($dt->isPast()) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'expire_le',
                            'message' => "La date d'expiration doit être dans le futur.",
                        ]],
                    ], 422);
                }

                if ($dt->isAfter(now()->addDays($dureeMaxJours)->addMinutes(5))) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'expire_le',
                            'message' => "La durée maximale pour un visiteur est de {$dureeMaxJours} jours.",
                        ]],
                    ], 422);
                }

                $expireLe = $dt;
            }
        } else {
            // Membre : expiration facultative (peut être permanente)
            if ($request->has('expire_le') && $request->input('expire_le') !== null) {
                try {
                    $dt = Carbon::parse($request->input('expire_le'));
                } catch (\Throwable) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'expire_le',
                            'message' => "Format de date d'expiration invalide.",
                        ]],
                    ], 422);
                }

                if ($dt->isPast()) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'expire_le',
                            'message' => "La date d'expiration doit être dans le futur.",
                        ]],
                    ], 422);
                }

                $expireLe = $dt;
            } else {
                $expireLe = null;
            }
        }

        $slug = LienCourt::genererSlug();
        $lienCourt = LienCourt::create([
            'slug' => $slug,
            'utilisateur_id' => $user?->id,
            'collection_id' => $type === 'collection' ? $collectionModel->id : null,
            'adresse_id' => $type === 'adresse' ? $adresseModel->id : null,
            'passage' => $type === 'adresse' ? $request->input('passage') : null,
            'visites' => 0,
            'expire_le' => $expireLe,
        ]);

        return response()->json([
            'slug' => $lienCourt->slug,
            'cible' => $type === 'adresse' ? [
                'type' => 'adresse',
                'bibliotheque' => $bibliotheque->identifiant,
                'adresse' => $adresseModel->canonique(),
                'niveau' => $niveau,
            ] : [
                'type' => 'collection',
                'id' => (string) $collectionModel->id,
            ],
            'passage' => $lienCourt->passage,
            'visites' => 0,
            'expire_le' => $lienCourt->expire_le?->toIso8601String(),
            'cree_le' => $lienCourt->created_at->toIso8601String(),
        ], 201);
    }

    /**
     * V12 : Ouvrir un lien court (route GET /app/liens-courts/{slug}).
     */
    public function show(Request $request, string $slug, Moteur $moteur): JsonResponse
    {
        /** @var LienCourt|null $lienCourt */
        $lienCourt = LienCourt::with(['adresse.bibliotheque', 'collection.pages.adresse.bibliotheque'])->where('slug', $slug)->first();

        if ($lienCourt === null || $lienCourt->masque_le !== null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'slug',
                    'message' => 'Lien court introuvable ou masqué.',
                ]],
            ], 404);
        }

        if ($lienCourt->estExpire()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_SHORT_LINK_EXPIRED',
                    'champ' => 'slug',
                    'message' => 'Ce lien a expiré.',
                ]],
            ], 410);
        }

        if ($lienCourt->collection_id !== null) {
            $col = $lienCourt->collection;
            if ($col === null || $col->masque_le !== null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'id',
                        'message' => 'Cette ressource n\'existe pas ou n\'est pas visible.',
                    ]],
                ], 404);
            }

            if (! $col->est_publique) {
                /** @var User|null $user */
                $user = $request->user('sanctum');
                if ($user === null || $col->utilisateur_id !== $user->id) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_NOT_FOUND',
                            'champ' => 'id',
                            'message' => 'Cette ressource n\'existe pas ou n\'est pas visible.',
                        ]],
                    ], 404);
                }
            }

            $pagesVisibles = [];
            foreach ($col->pages as $pageCol) {
                $adr = $pageCol->adresse;
                if ($adr === null || $adr->estBannie()) {
                    continue;
                }

                $pagesVisibles[] = [
                    'position' => (int) $pageCol->position,
                    'bibliotheque' => $adr->bibliotheque->identifiant,
                    'adresse' => $adr->canonique(),
                ];
            }

            $cible = [
                'type' => 'collection',
                'collection' => [
                    'id' => (string) $col->id,
                    'nom' => $col->nom,
                    'description' => $col->description ?? '',
                    'nombre_pages' => count($pagesVisibles),
                    'maj_le' => $col->updated_at->toIso8601String(),
                    'pages' => $pagesVisibles,
                ],
            ];
        } else {
            $adr = $lienCourt->adresse;
            if ($adr === null || $adr->estBannie()) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'adresse',
                        'message' => 'Cette ressource n\'existe pas ou n\'est pas visible.',
                    ]],
                ], 404);
            }

            if ($adr->page !== null) {
                $bannis = TexteBanni::where('statut', 'applique')->pluck('texte');
                if ($bannis->isNotEmpty()) {
                    $pageTexte = $moteur->lire($adr->canonique());
                    foreach ($bannis as $banni) {
                        if (str_contains($pageTexte, $banni)) {
                            return response()->json([
                                'erreurs' => [[
                                    'code' => 'ERR_NOT_FOUND',
                                    'champ' => 'adresse',
                                    'message' => 'Cette ressource n\'existe pas ou n\'est pas visible.',
                                ]],
                            ], 404);
                        }
                    }
                }
            }

            $isLivre = $adr->estUnLivre();
            $cible = [
                'type' => 'adresse',
                'bibliotheque' => $adr->bibliotheque->identifiant,
                'adresse' => $adr->canonique(),
                'niveau' => $isLivre ? 'livre' : 'page',
                'adresse_a_ouvrir' => $isLivre ? "{$adr->canonique()}:1" : $adr->canonique(),
            ];
        }

        $lienCourt->increment('visites');

        return response()->json([
            'slug' => $lienCourt->slug,
            'cible' => $cible,
            'passage' => $lienCourt->passage,
            'expire_le' => $lienCourt->expire_le?->toIso8601String(),
        ]);
    }

    /**
     * M11 : Lister mes liens courts (route GET /app/moi/liens-courts).
     */
    public function mesLiensCourts(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->has('lot')) {
            $lotBrut = $request->input('lot');
            if (! is_numeric($lotBrut) || (int) $lotBrut < 1 || (int) $lotBrut != $lotBrut) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'lot',
                        'message' => 'Le numéro du lot doit être supérieur ou égal à 1.',
                    ]],
                ], 422);
            }
        }
        $lot = max(1, (int) $request->input('lot', 1));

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
        $taille = max(1, min(50, (int) $request->input('taille', 20)));

        $query = LienCourt::with(['adresse.bibliotheque', 'collection'])
            ->where('utilisateur_id', $user->id)
            ->orderByDesc('created_at');

        $total = $query->count();
        $liens = $query->skip(($lot - 1) * $taille)->take($taille)->get();

        $elements = $liens->map(function (LienCourt $l): array {
            if ($l->collection_id !== null) {
                $cible = [
                    'type' => 'collection',
                    'id' => (string) $l->collection_id,
                ];
            } else {
                $cible = [
                    'type' => 'adresse',
                    'bibliotheque' => $l->adresse->bibliotheque->identifiant,
                    'adresse' => $l->adresse->canonique(),
                    'niveau' => $l->adresse->estUnLivre() ? 'livre' : 'page',
                ];
            }

            return [
                'slug' => $l->slug,
                'cible' => $cible,
                'passage' => $l->passage,
                'visites' => (int) $l->visites,
                'expire_le' => $l->expire_le?->toIso8601String(),
                'cree_le' => $l->created_at->toIso8601String(),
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
     * M11 : Supprimer un de mes liens courts (route DELETE /app/moi/liens-courts/{slug}).
     */
    public function destroy(Request $request, string $slug): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $lien = LienCourt::where('slug', $slug)->where('utilisateur_id', $user->id)->first();
        if ($lien === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'slug',
                    'message' => 'Lien court introuvable.',
                ]],
            ], 404);
        }

        $lien->delete();

        return response()->noContent();
    }
}
