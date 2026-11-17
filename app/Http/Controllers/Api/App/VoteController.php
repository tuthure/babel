<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VoteController extends Controller
{
    /**
     * M7 : Voter pour ou contre une page (route PUT /app/pages/{adresse}/vote).
     */
    public function voter(Request $request, string $adresse): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // 1. Validation de la valeur du vote (+1 ou -1)
        $valeur = $request->input('valeur');
        if ($valeur !== 1 && $valeur !== -1 && $valeur !== '1' && $valeur !== '-1') {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'valeur',
                        'message' => 'Le vote doit valoir 1 ou -1.',
                    ],
                ],
            ], 422);
        }
        $valeurInt = (int) $valeur;

        // 2. Contrôle de l'adresse par le moteur (F5)
        AdresseMoteur::analyser($adresse);

        // 3. Bibliothèque cible
        $locale = Bibliotheque::locale();
        $targetIdentifiant = $request->query('bibliotheque');

        if ($targetIdentifiant !== null && $targetIdentifiant !== $locale->identifiant) {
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
        } else {
            $targetBiblio = $locale;
        }

        $adresseModel = Adresse::trouverOuCreer($adresse, $targetBiblio);

        // 4. Règle 10 : un seul vote par membre et par page (enregistre ou remplace)
        $voteExistant = Vote::where('utilisateur_id', $user->id)
            ->where('adresse_id', $adresseModel->id)
            ->first();

        if ($voteExistant !== null) {
            Vote::where('utilisateur_id', $user->id)
                ->where('adresse_id', $adresseModel->id)
                ->update([
                    'valeur' => $valeurInt,
                    'updated_at' => now(),
                ]);
        } else {
            Vote::create([
                'utilisateur_id' => $user->id,
                'adresse_id' => $adresseModel->id,
                'valeur' => $valeurInt,
            ]);
        }

        // 5. Recalcul du score de la page
        $scoreVotes = (int) $adresseModel->votes()->sum('valeur');
        $scoreMarquePages = (int) $adresseModel->marquePages()->count();
        $score = $scoreVotes + $scoreMarquePages;

        return response()->json([
            'bibliotheque' => $targetBiblio->identifiant,
            'adresse' => $adresse,
            'mon_vote' => $valeurInt,
            'score' => $score,
        ]);
    }

    /**
     * M7 : Retirer mon vote (route DELETE /app/pages/{adresse}/vote).
     */
    public function retirer(Request $request, string $adresse): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // 1. Contrôle de l'adresse par le moteur (F5)
        AdresseMoteur::analyser($adresse);

        // 2. Bibliothèque cible
        $locale = Bibliotheque::locale();
        $targetIdentifiant = $request->query('bibliotheque');

        if ($targetIdentifiant !== null && $targetIdentifiant !== $locale->identifiant) {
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
        } else {
            $targetBiblio = $locale;
        }

        $adresseModel = Adresse::trouverOuCreer($adresse, $targetBiblio);

        // 3. Retrait du vote
        Vote::where('utilisateur_id', $user->id)
            ->where('adresse_id', $adresseModel->id)
            ->delete();

        // 4. Recalcul du score
        $scoreVotes = (int) $adresseModel->votes()->sum('valeur');
        $scoreMarquePages = (int) $adresseModel->marquePages()->count();
        $score = $scoreVotes + $scoreMarquePages;

        return response()->json([
            'bibliotheque' => $targetBiblio->identifiant,
            'adresse' => $adresse,
            'mon_vote' => null,
            'score' => $score,
        ]);
    }

    /**
     * M7 : Mes votes (route GET /app/moi/votes).
     */
    public function mesVotes(Request $request): JsonResponse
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

        $query = $user->votes()->with('adresse.bibliotheque');
        $total = $query->count();

        $elements = $query->orderByDesc('created_at')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get()
            ->map(fn (Vote $vote): array => [
                'bibliotheque' => $vote->adresse->bibliotheque->identifiant,
                'adresse' => $vote->adresse->canonique(),
                'valeur' => (int) $vote->valeur,
                'cree_le' => $vote->created_at->toIso8601String(),
            ])->values()->all();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }
}
