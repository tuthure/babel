<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExportImportController extends Controller
{
    /**
     * M11 : Exporter mes données (route GET /app/moi/export).
     */
    public function exporter(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $locale = Bibliotheque::locale();

        // 1. Profil
        $profil = [
            'pseudo' => $user->pseudo,
            'email' => $user->email,
            'cree_le' => $user->created_at->toIso8601String(),
        ];

        // 2. Marque-pages
        $marquePages = $user->marquePages()
            ->with('adresse.bibliotheque')
            ->orderBy('created_at')
            ->get()
            ->map(fn (MarquePage $mp): array => [
                'bibliotheque' => $mp->adresse->bibliotheque->identifiant,
                'adresse' => $mp->adresse->canonique(),
                'titre' => $mp->titre,
                'cree_le' => $mp->created_at->toIso8601String(),
            ])->values()->all();

        // 3. Collections
        $collectionsModel = $user->collections()
            ->with(['pages.adresse.bibliotheque'])
            ->orderBy('created_at')
            ->get();

        $collectionIdToIndex = [];
        $collections = [];
        foreach ($collectionsModel as $idx => $col) {
            $collectionIdToIndex[$col->id] = $idx;
            $pages = $col->pages->map(fn (CollectionPage $cp): array => [
                'position' => (int) $cp->position,
                'bibliotheque' => $cp->adresse->bibliotheque->identifiant,
                'adresse' => $cp->adresse->canonique(),
            ])->values()->all();

            $collections[] = [
                'nom' => $col->nom,
                'description' => $col->description ?? '',
                'est_publique' => (bool) $col->est_publique,
                'pages' => $pages,
                'cree_le' => $col->created_at->toIso8601String(),
            ];
        }

        // 4. Annotations
        $annotations = $user->annotations()
            ->with('adresse.bibliotheque')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Annotation $a): array => [
                'bibliotheque' => $a->adresse->bibliotheque->identifiant,
                'adresse' => $a->adresse->canonique(),
                'contenu' => $a->contenu,
                'est_publique' => (bool) $a->est_publique,
                'cree_le' => $a->created_at->toIso8601String(),
                'maj_le' => $a->updated_at->toIso8601String(),
            ])->values()->all();

        // 5. Votes
        $votes = $user->votes()
            ->with('adresse.bibliotheque')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Vote $v): array => [
                'bibliotheque' => $v->adresse->bibliotheque->identifiant,
                'adresse' => $v->adresse->canonique(),
                'valeur' => (int) $v->valeur,
                'cree_le' => $v->created_at->toIso8601String(),
            ])->values()->all();

        // 6. Recherches
        $recherches = $user->recherches()
            ->orderBy('created_at')
            ->get()
            ->map(fn (Recherche $r): array => [
                'texte' => $r->texte,
                'mode' => $r->mode,
                'portee' => $r->portee,
                'cree_le' => $r->created_at->toIso8601String(),
            ])->values()->all();

        // 7. Liens courts
        $liensCourts = $user->liensCourts()
            ->with('adresse.bibliotheque')
            ->orderBy('created_at')
            ->get()
            ->map(function (LienCourt $l) use ($collectionIdToIndex): array {
                if ($l->collection_id !== null && isset($collectionIdToIndex[$l->collection_id])) {
                    $cible = [
                        'type' => 'collection',
                        'collection' => $collectionIdToIndex[$l->collection_id],
                    ];
                } else {
                    $cible = [
                        'type' => 'adresse',
                        'bibliotheque' => $l->adresse->bibliotheque->identifiant,
                        'adresse' => $l->adresse->canonique(),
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

        $data = [
            'format' => 'babel-export/v1',
            'exporte_le' => now()->toIso8601String(),
            'bibliotheque' => $locale->identifiant,
            'profil' => $profil,
            'marque_pages' => $marquePages,
            'collections' => $collections,
            'annotations' => $annotations,
            'votes' => $votes,
            'recherches' => $recherches,
            'liens_courts' => $liensCourts,
        ];

        $dateFichier = now()->toDateString();
        $filename = "babel-export-{$locale->identifiant}-{$dateFichier}.json";

        return response()->json($data, 200, [
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * M12 : Importer un export (route POST /app/moi/import).
     */
    public function importer(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        $erreurs = [];

        // Validation format
        if (($data['format'] ?? null) !== 'babel-export/v1') {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => 'format',
                'message' => 'Le format doit être babel-export/v1.',
            ];
        }

        if (! isset($data['bibliotheque']) || ! is_string($data['bibliotheque']) || trim($data['bibliotheque']) === '') {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => 'bibliotheque',
                'message' => 'La bibliothèque d\'origine est obligatoire.',
            ];
        }

        if (! isset($data['profil']) || ! is_array($data['profil'])) {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => 'profil',
                'message' => 'Le profil est obligatoire.',
            ];
        }

        // Validation des marque-pages
        if (! isset($data['marque_pages']) || ! is_array($data['marque_pages'])) {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => 'marque_pages',
                'message' => 'Le tableau des marque-pages est obligatoire.',
            ];
        } else {
            foreach ($data['marque_pages'] as $i => $mp) {
                if (! is_array($mp) || ! isset($mp['adresse']) || ! is_string($mp['adresse'])) {
                    $erreurs[] = [
                        'code' => 'ERR_INVALID_IMPORT',
                        'champ' => "marque_pages[{$i}].adresse",
                        'message' => 'L\'adresse du marque-page est invalide.',
                    ];
                } else {
                    try {
                        AdresseMoteur::analyser($mp['adresse']);
                    } catch (ErreurMoteur) {
                        $erreurs[] = [
                            'code' => 'ERR_INVALID_IMPORT',
                            'champ' => "marque_pages[{$i}].adresse",
                            'message' => 'Cette adresse est mal écrite ou hors limites.',
                        ];
                    }
                }
            }
        }

        // Validation des collections
        if (! isset($data['collections']) || ! is_array($data['collections'])) {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => 'collections',
                'message' => 'Le tableau des collections est obligatoire.',
            ];
        } else {
            foreach ($data['collections'] as $i => $col) {
                if (! is_array($col) || ! isset($col['nom']) || ! is_string($col['nom']) || trim($col['nom']) === '') {
                    $erreurs[] = [
                        'code' => 'ERR_INVALID_IMPORT',
                        'champ' => "collections[{$i}].nom",
                        'message' => 'Le nom de la collection est obligatoire.',
                    ];
                }
                if (isset($col['pages']) && is_array($col['pages'])) {
                    foreach ($col['pages'] as $j => $page) {
                        if (! is_array($page) || ! isset($page['adresse']) || ! is_string($page['adresse'])) {
                            $erreurs[] = [
                                'code' => 'ERR_INVALID_IMPORT',
                                'champ' => "collections[{$i}].pages[{$j}].adresse",
                                'message' => 'L\'adresse de la page est invalide.',
                            ];
                        } else {
                            try {
                                AdresseMoteur::analyser($page['adresse']);
                            } catch (ErreurMoteur) {
                                $erreurs[] = [
                                    'code' => 'ERR_INVALID_IMPORT',
                                    'champ' => "collections[{$i}].pages[{$j}].adresse",
                                    'message' => 'Cette adresse est mal écrite ou hors limites.',
                                ];
                            }
                        }
                    }
                }
            }
        }

        // Validation des annotations
        if (! isset($data['annotations']) || ! is_array($data['annotations'])) {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => 'annotations',
                'message' => 'Le tableau des annotations est obligatoire.',
            ];
        } else {
            foreach ($data['annotations'] as $i => $ann) {
                if (! is_array($ann) || ! isset($ann['adresse']) || ! is_string($ann['adresse'])) {
                    $erreurs[] = [
                        'code' => 'ERR_INVALID_IMPORT',
                        'champ' => "annotations[{$i}].adresse",
                        'message' => 'L\'adresse de l\'annotation est invalide.',
                    ];
                } else {
                    try {
                        AdresseMoteur::analyser($ann['adresse']);
                    } catch (ErreurMoteur) {
                        $erreurs[] = [
                            'code' => 'ERR_INVALID_IMPORT',
                            'champ' => "annotations[{$i}].adresse",
                            'message' => 'Cette adresse est mal écrite ou hors limites.',
                        ];
                    }
                }
            }
        }

        if (! empty($erreurs)) {
            return response()->json(['erreurs' => $erreurs], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $locale = Bibliotheque::locale();

        $nbMpImportes = 0;
        $nbMpFusionnes = 0;
        $nbColImportees = 0;
        $nbAnnImportees = 0;
        $aConvertir = 0;

        DB::transaction(function () use (
            $data,
            $user,
            $locale,
            &$nbMpImportes,
            &$nbMpFusionnes,
            &$nbColImportees,
            &$nbAnnImportees,
            &$aConvertir
        ) {
            // 1. Importer les marque-pages
            foreach ($data['marque_pages'] as $mpData) {
                $biblioOrigine = $mpData['bibliotheque'] ?? $data['bibliotheque'];
                $biblio = Bibliotheque::firstOrCreate(
                    ['identifiant' => $biblioOrigine],
                    ['nom' => "Bibliothèque {$biblioOrigine}", 'etat' => 'en_ligne']
                );

                $adresse = Adresse::trouverOuCreer($mpData['adresse'], $biblio);

                // Règle 20 : fusion si déjà présent chez ce membre
                $existant = MarquePage::where('utilisateur_id', $user->id)
                    ->where('adresse_id', $adresse->id)
                    ->first();

                if ($existant !== null) {
                    $nbMpFusionnes++;
                } else {
                    MarquePage::create([
                        'utilisateur_id' => $user->id,
                        'adresse_id' => $adresse->id,
                        'titre' => $mpData['titre'] ?? null,
                    ]);
                    $nbMpImportes++;
                }

                if ($biblio->id !== $locale->id) {
                    $aConvertir++;
                }
            }

            // 2. Importer les collections (arrivent privées)
            foreach ($data['collections'] as $colData) {
                $collection = Collection::create([
                    'utilisateur_id' => $user->id,
                    'nom' => $colData['nom'],
                    'description' => $colData['description'] ?? '',
                    'est_publique' => false, // Règle M12 : arrive privée
                ]);
                $nbColImportees++;

                if (isset($colData['pages']) && is_array($colData['pages'])) {
                    foreach ($colData['pages'] as $pageData) {
                        $biblioOrigine = $pageData['bibliotheque'] ?? $data['bibliotheque'];
                        $biblio = Bibliotheque::firstOrCreate(
                            ['identifiant' => $biblioOrigine],
                            ['nom' => "Bibliothèque {$biblioOrigine}", 'etat' => 'en_ligne']
                        );

                        $adresse = Adresse::trouverOuCreer($pageData['adresse'], $biblio);

                        CollectionPage::create([
                            'collection_id' => $collection->id,
                            'adresse_id' => $adresse->id,
                            'position' => (int) $pageData['position'],
                        ]);

                        if ($biblio->id !== $locale->id) {
                            $aConvertir++;
                        }
                    }
                }
            }

            // 3. Importer les annotations (arrivent privées)
            foreach ($data['annotations'] as $annData) {
                $biblioOrigine = $annData['bibliotheque'] ?? $data['bibliotheque'];
                $biblio = Bibliotheque::firstOrCreate(
                    ['identifiant' => $biblioOrigine],
                    ['nom' => "Bibliothèque {$biblioOrigine}", 'etat' => 'en_ligne']
                );

                $adresse = Adresse::trouverOuCreer($annData['adresse'], $biblio);

                Annotation::create([
                    'utilisateur_id' => $user->id,
                    'adresse_id' => $adresse->id,
                    'contenu' => $annData['contenu'],
                    'est_publique' => false, // Règle M12 : arrive privée
                ]);
                $nbAnnImportees++;

                if ($biblio->id !== $locale->id) {
                    $aConvertir++;
                }
            }
        });

        return response()->json([
            'importes' => [
                'marque_pages' => $nbMpImportes,
                'collections' => $nbColImportees,
                'annotations' => $nbAnnImportees,
            ],
            'fusionnes' => $nbMpFusionnes,
            'a_convertir' => $aConvertir,
        ], 202);
    }

    /**
     * M12 : Avancement de la conversion (route GET /app/moi/import).
     */
    public function etatImport(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $locale = Bibliotheque::locale();

        $nbMp = $user->marquePages()
            ->whereHas('adresse', fn ($q) => $q->where('bibliotheque_id', '!=', $locale->id))
            ->count();

        $nbCol = CollectionPage::whereIn('collection_id', $user->collections()->pluck('id'))
            ->whereHas('adresse', fn ($q) => $q->where('bibliotheque_id', '!=', $locale->id))
            ->count();

        $nbAnn = $user->annotations()
            ->whereHas('adresse', fn ($q) => $q->where('bibliotheque_id', '!=', $locale->id))
            ->count();

        $totalAConvertir = $nbMp + $nbCol + $nbAnn;

        return response()->json([
            'a_convertir' => $totalAConvertir,
            'derniere_tentative_le' => null,
        ]);
    }
}
