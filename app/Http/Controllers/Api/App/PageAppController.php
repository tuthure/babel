<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class PageAppController extends Controller
{
    /**
     * V1, V14, V16, M3, M7, M13 : Lire une page enrichie (route GET /app/pages/{adresse}).
     */
    public function lire(Request $request, string $adresse, Moteur $moteur): JsonResponse
    {
        // 1. Contrôle préalable de la syntaxe et des bornes de l'adresse (F5)
        // Les bornes sont identiques dans toutes les bibliothèques.
        AdresseMoteur::analyser($adresse);

        // 2. Adresse du livre (sans la page)
        [$adresseLivre] = explode(':', $adresse, 2);

        $locale = Bibliotheque::locale();
        $targetIdentifiant = $request->query('bibliotheque');

        // 3. Lecture du texte (locale ou chez un pair)
        if ($targetIdentifiant === null || $targetIdentifiant === $locale->identifiant) {
            $targetBiblio = $locale;
            $texte = $moteur->lire($adresse);
        } else {
            /** @var Bibliotheque|null $targetBiblio */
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

            $url = rtrim($targetBiblio->url_actuelle ?? '', '/') . '/api/v1/pages/' . $adresse;

            try {
                $response = Http::timeout(2)
                    ->withToken(config('babel.network_token', ''))
                    ->get($url);

                if ($response->status() === 429) {
                    $retryAfter = $response->header('Retry-After');
                    $resp = response()->json([
                        'erreurs' => [
                            [
                                'code' => 'ERR_PEER_BUSY',
                                'champ' => 'bibliotheque',
                                'message' => "La bibliothèque {$targetBiblio->nom} est occupée, réessayez plus tard.",
                            ],
                        ],
                    ], 503);
                    if ($retryAfter !== null) {
                        $resp->header('Retry-After', $retryAfter);
                    }

                    return $resp;
                }

                if (!$response->successful()) {
                    if ($response->status() >= 500) {
                        $targetBiblio->increment('echecs_consecutifs');

                        return response()->json([
                            'erreurs' => [
                                [
                                    'code' => 'ERR_PEER_UNREACHABLE',
                                    'champ' => 'bibliotheque',
                                    'message' => "La bibliothèque {$targetBiblio->nom} ne répond pas.",
                                ],
                            ],
                        ], 502);
                    }

                    return response()->json($response->json(), $response->status());
                }

                $texte = $response->json('texte');
                if (!is_string($texte)) {
                    $targetBiblio->increment('echecs_consecutifs');

                    return response()->json([
                        'erreurs' => [
                            [
                                'code' => 'ERR_PEER_UNREACHABLE',
                                'champ' => 'bibliotheque',
                                'message' => "La bibliothèque {$targetBiblio->nom} a répondu hors contrat.",
                            ],
                        ],
                    ], 502);
                }

                $targetBiblio->update([
                    'echecs_consecutifs' => 0,
                    'dernier_contact_le' => now(),
                ]);
            } catch (\Throwable) {
                $targetBiblio->increment('echecs_consecutifs');

                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_PEER_UNREACHABLE',
                            'champ' => 'bibliotheque',
                            'message' => "La bibliothèque {$targetBiblio->nom} ne répond pas.",
                        ],
                    ],
                ], 502);
            }
        }

        // 4. Modèle Adresse et vérification des textes bannis appliqués (Règle 18)
        $adresseModel = Adresse::trouverOuCreer($adresse, $targetBiblio);

        if ($adresseModel->texte_banni_id === null) {
            $textesAppliques = TexteBanni::where('statut', 'applique')->get();
            foreach ($textesAppliques as $tb) {
                if (str_contains($texte, $tb->texte)) {
                    $adresseModel->update(['texte_banni_id' => $tb->id]);
                    break;
                }
            }
        }
        $estBannie = $adresseModel->texte_banni_id !== null;

        // 5. Score de la page (votes et marque-pages des membres locaux)
        $scoreVotes = (int) $adresseModel->votes()->sum('valeur');
        $scoreMarquePages = (int) $adresseModel->marquePages()->count();
        $score = $scoreVotes + $scoreMarquePages;

        // 6. Contexte du membre connecté (si authentifié avec Sanctum)
        $user = $request->user('sanctum');
        $monVote = null;
        $marquePage = null;

        if ($user !== null) {
            $vote = $adresseModel->votes()->where('utilisateur_id', $user->id)->first();
            $monVote = $vote !== null ? (int) $vote->valeur : null;

            $mp = $adresseModel->marquePages()->where('utilisateur_id', $user->id)->first();
            $marquePage = $mp !== null ? [
                'id' => (string) $mp->id,
                'titre' => $mp->titre,
            ] : null;
        }

        // 7. Annotations visibles
        $annotationsQuery = $adresseModel->annotations()
            ->with(['utilisateur', 'adresse'])
            ->orderByDesc('created_at');

        if ($user !== null) {
            $annotationsQuery->where(function ($query) use ($user, $estBannie) {
                $query->where('utilisateur_id', $user->id);
                if (!$estBannie) {
                    $query->orWhere(function ($q) {
                        $q->where('est_publique', true)
                            ->whereNull('masque_le');
                    });
                }
            });
        } else {
            if ($estBannie) {
                $annotationsQuery->whereRaw('0 = 1');
            } else {
                $annotationsQuery->where('est_publique', true)
                    ->whereNull('masque_le');
            }
        }

        $annotations = $annotationsQuery->get()->map(function (Annotation $annotation) use ($targetBiblio, $adresse, $user, $estBannie, $locale): array {
            return [
                'id' => (string) $annotation->id,
                'bibliotheque' => $targetBiblio->identifiant,
                'adresse' => $adresse,
                'contenu' => $annotation->contenu,
                'est_publique' => (bool) $annotation->est_publique,
                'masquee' => (bool) ($annotation->masque_le !== null || $estBannie),
                'a_convertir' => (bool) ($annotation->adresse->bibliotheque_id !== $locale->id),
                'auteur' => [
                    'pseudo' => $annotation->utilisateur->pseudo,
                ],
                'est_a_moi' => $user !== null && $annotation->utilisateur_id === $user->id,
                'cree_le' => $annotation->created_at->toIso8601String(),
                'maj_le' => $annotation->updated_at->toIso8601String(),
            ];
        })->values()->all();

        return response()->json([
            'bibliotheque' => $targetBiblio->identifiant,
            'adresse' => $adresse,
            'adresse_livre' => $adresseLivre,
            'texte' => $texte,
            'score' => $score,
            'mon_vote' => $monVote,
            'marque_page' => $marquePage,
            'annotations' => $annotations,
        ]);
    }
}
