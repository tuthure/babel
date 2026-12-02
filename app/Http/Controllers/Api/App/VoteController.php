<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\LotPaginationRequest;
use App\Http\Requests\Vote\VoterPageRequest;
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
    public function voter(VoterPageRequest $request, string $adresse): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $valeurInt = (int) $request->validated('valeur');

        AdresseMoteur::analyser($adresse);

        $locale = Bibliotheque::locale();
        $targetBiblio = $this->resoudreBibliothequeCible($request->query('bibliotheque'), $locale);
        if ($targetBiblio instanceof JsonResponse) {
            return $targetBiblio;
        }

        $adresseModel = Adresse::trouverOuCreer($adresse, $targetBiblio);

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

        return response()->json([
            'bibliotheque' => $targetBiblio->identifiant,
            'adresse' => $adresse,
            'mon_vote' => $valeurInt,
            'score' => $this->calculerScore($adresseModel),
        ]);
    }

    /**
     * M7 : Retirer mon vote (route DELETE /app/pages/{adresse}/vote).
     */
    public function retirer(Request $request, string $adresse): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        AdresseMoteur::analyser($adresse);

        $locale = Bibliotheque::locale();
        $targetBiblio = $this->resoudreBibliothequeCible($request->query('bibliotheque'), $locale);
        if ($targetBiblio instanceof JsonResponse) {
            return $targetBiblio;
        }

        $adresseModel = Adresse::trouverOuCreer($adresse, $targetBiblio);

        Vote::where('utilisateur_id', $user->id)
            ->where('adresse_id', $adresseModel->id)
            ->delete();

        return response()->json([
            'bibliotheque' => $targetBiblio->identifiant,
            'adresse' => $adresse,
            'mon_vote' => null,
            'score' => $this->calculerScore($adresseModel),
        ]);
    }

    /**
     * M7 : Mes votes (route GET /app/moi/votes).
     */
    public function mesVotes(LotPaginationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lot = $request->lot();
        $taille = $request->taille();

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

    private function calculerScore(Adresse $adresse): int
    {
        return (int) $adresse->votes()->sum('valeur') + (int) $adresse->marquePages()->count();
    }
}
