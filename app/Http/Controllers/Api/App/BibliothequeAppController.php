<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\TexteBanni;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class BibliothequeAppController extends Controller
{
    /**
     * V16, V21, A9 : Bibliothèques du réseau (route GET /app/bibliotheques).
     */
    public function index(): JsonResponse
    {
        // Règle 5 : La bibliothèque locale est toujours présente et en premier
        Bibliotheque::locale();

        $bibliotheques = Bibliotheque::orderByDesc('est_locale')
            ->orderBy('identifiant')
            ->get();

        $elements = $bibliotheques->map(fn (Bibliotheque $b): array => [
            'identifiant' => $b->identifiant,
            'nom' => $b->nom,
            'description' => $b->description ?? '',
            'est_locale' => (bool) $b->est_locale,
            'etat' => $b->est_locale ? 'en_ligne' : ($b->etat ?? 'inconnu'),
            'dernier_contact_le' => $b->dernier_contact_le?->toIso8601String(),
            'cle_changee_le' => $b->cle_changee_le?->toIso8601String(),
            'application_web' => $b->application_web,
        ])->values()->all();

        return response()->json([
            'elements' => $elements,
        ]);
    }

    /**
     * V13, V21 : Collections publiques d'une bibliothèque (route GET /app/bibliotheques/{identifiant}/collections).
     */
    public function collections(Request $request, string $identifiant): JsonResponse
    {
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

        $biblio = Bibliotheque::where('identifiant', $identifiant)->first();
        if ($biblio === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'identifiant',
                    'message' => 'Bibliothèque introuvable.',
                ]],
            ], 404);
        }

        if ($biblio->est_locale) {
            $query = Collection::where('est_publique', true)
                ->whereNull('masque_le')
                ->orderByDesc('updated_at');

            $total = $query->count();
            $collections = $query->skip(($lot - 1) * $taille)->take($taille)->get();

            $elements = $collections->map(function (Collection $collection): array {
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

        // Appel distant
        try {
            $url = rtrim($biblio->url_actuelle, '/').'/api/v1/collections';
            $res = Http::timeout(2.0)->get($url, [
                'lot' => $lot,
                'taille' => $taille,
            ]);
        } catch (\Throwable) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_UNREACHABLE',
                    'champ' => 'identifiant',
                    'message' => 'Le pair distant est injoignable ou a expiré.',
                ]],
            ], 502);
        }

        if ($res->status() === 429) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_BUSY',
                    'champ' => 'identifiant',
                    'message' => 'Le pair distant est trop sollicité.',
                ]],
            ], 503);
        }

        if ($res->status() === 404) {
            return response()->json($res->json(), 404);
        }

        if (! $res->successful()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_UNREACHABLE',
                    'champ' => 'identifiant',
                    'message' => 'Erreur retournée par le pair distant.',
                ]],
            ], 502);
        }

        return response()->json($res->json(), 200);
    }

    /**
     * V13, V21 : Une collection publique d'une bibliothèque (route GET /app/bibliotheques/{identifiant}/collections/{id}).
     */
    public function collection(string $identifiant, string $id, Moteur $moteur): JsonResponse
    {
        $biblio = Bibliotheque::where('identifiant', $identifiant)->first();
        if ($biblio === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'identifiant',
                    'message' => 'Bibliothèque introuvable.',
                ]],
            ], 404);
        }

        if ($biblio->est_locale) {
            $collection = Collection::with(['pages.adresse.bibliotheque'])->find($id);

            if ($collection === null || ! $collection->estVisiblePubliquement()) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'id',
                        'message' => 'Cette ressource n\'existe pas ou n\'est pas visible.',
                    ]],
                ], 404);
            }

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

        // Appel distant
        try {
            $url = rtrim($biblio->url_actuelle, '/').'/api/v1/collections/'.$id;
            $res = Http::timeout(2.0)->get($url);
        } catch (\Throwable) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_UNREACHABLE',
                    'champ' => 'identifiant',
                    'message' => 'Le pair distant est injoignable ou a expiré.',
                ]],
            ], 502);
        }

        if ($res->status() === 429) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_BUSY',
                    'champ' => 'identifiant',
                    'message' => 'Le pair distant est trop sollicité.',
                ]],
            ], 503);
        }

        if ($res->status() === 404) {
            return response()->json($res->json(), 404);
        }

        if (! $res->successful()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_UNREACHABLE',
                    'champ' => 'identifiant',
                    'message' => 'Erreur retournée par le pair distant.',
                ]],
            ], 502);
        }

        $data = $res->json();

        // Règle contrat : retrait des pages contenant un texte banni local appliqué
        $bannis = TexteBanni::where('statut', 'applique')->pluck('texte');
        if ($bannis->isNotEmpty() && isset($data['pages']) && is_array($data['pages'])) {
            $filteredPages = [];
            foreach ($data['pages'] as $p) {
                $adrStr = $p['adresse'] ?? '';
                $hasBanni = false;
                if ($adrStr !== '') {
                    try {
                        $textePage = $moteur->lire($adrStr);
                        foreach ($bannis as $b) {
                            if (str_contains($textePage, $b)) {
                                $hasBanni = true;
                                break;
                            }
                        }
                    } catch (\Throwable) {
                        // ignore
                    }
                }
                if (! $hasBanni) {
                    $filteredPages[] = $p;
                }
            }
            $data['pages'] = $filteredPages;
            $data['nombre_pages'] = count($filteredPages);
        }

        return response()->json($data, 200);
    }

    /**
     * V13, V21 : Pages populaires d'une bibliothèque (route GET /app/bibliotheques/{identifiant}/pages-populaires).
     */
    public function pagesPopulaires(Request $request, string $identifiant, Moteur $moteur): JsonResponse
    {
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

        $biblio = Bibliotheque::where('identifiant', $identifiant)->first();
        if ($biblio === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'identifiant',
                    'message' => 'Bibliothèque introuvable.',
                ]],
            ], 404);
        }

        if ($biblio->est_locale) {
            $calculScoreSql = '(COALESCE((SELECT SUM(valeur) FROM votes WHERE votes.adresse_id = adresses.id), 0) + (SELECT COUNT(*) FROM marque_pages WHERE marque_pages.adresse_id = adresses.id))';

            $adresses = Adresse::with('bibliotheque')
                ->where('bibliotheque_id', $biblio->id)
                ->whereNull('texte_banni_id')
                ->whereNotNull('page')
                ->select('adresses.*')
                ->selectRaw("{$calculScoreSql} as score_total")
                ->whereRaw("{$calculScoreSql} > 0")
                ->orderByDesc('score_total')
                ->take($taille)
                ->get();

            $elements = $adresses->map(fn (Adresse $adresse): array => [
                'bibliotheque' => $adresse->bibliotheque->identifiant,
                'adresse' => $adresse->canonique(),
                'score' => (int) $adresse->getAttribute('score_total'),
            ])->values()->all();

            return response()->json([
                'elements' => $elements,
            ]);
        }

        // Appel distant
        try {
            $url = rtrim($biblio->url_actuelle, '/').'/api/v1/pages-populaires';
            $res = Http::timeout(2.0)->get($url, [
                'taille' => $taille,
            ]);
        } catch (\Throwable) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_UNREACHABLE',
                    'champ' => 'identifiant',
                    'message' => 'Le pair distant est injoignable ou a expiré.',
                ]],
            ], 502);
        }

        if ($res->status() === 429) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_BUSY',
                    'champ' => 'identifiant',
                    'message' => 'Le pair distant est trop sollicité.',
                ]],
            ], 503);
        }

        if (! $res->successful()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_PEER_UNREACHABLE',
                    'champ' => 'identifiant',
                    'message' => 'Erreur retournée par le pair distant.',
                ]],
            ], 502);
        }

        $data = $res->json();

        // Règle contrat : filtrer les pages qui contiennent un texte banni local appliqué
        $bannis = TexteBanni::where('statut', 'applique')->pluck('texte');
        if ($bannis->isNotEmpty() && isset($data['elements']) && is_array($data['elements'])) {
            $filteredElements = [];
            foreach ($data['elements'] as $elem) {
                $adrStr = $elem['adresse'] ?? '';
                $hasBanni = false;
                if ($adrStr !== '') {
                    try {
                        $textePage = $moteur->lire($adrStr);
                        foreach ($bannis as $b) {
                            if (str_contains($textePage, $b)) {
                                $hasBanni = true;
                                break;
                            }
                        }
                    } catch (\Throwable) {
                        // ignore
                    }
                }
                if (! $hasBanni) {
                    $filteredElements[] = $elem;
                }
            }
            $data['elements'] = $filteredElements;
        }

        return response()->json($data, 200);
    }
}
