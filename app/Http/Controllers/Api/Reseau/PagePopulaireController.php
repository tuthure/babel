<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PagePopulaireController extends Controller
{
    /**
     * B4 : Pages les plus populaires (route GET /pages-populaires).
     */
    public function __invoke(Request $request): JsonResponse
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

        $calculScoreSql = '(COALESCE((SELECT SUM(valeur) FROM votes WHERE votes.adresse_id = adresses.id), 0) + (SELECT COUNT(*) FROM marque_pages WHERE marque_pages.adresse_id = adresses.id))';

        $adresses = Adresse::with('bibliotheque')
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
}
