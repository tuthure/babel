<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\User;
use App\Services\NormaliseurTexte;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class RechercheAppController extends Controller
{
    /**
     * V4, V5, V6, M8 : Chercher un texte dans la bibliothèque (route POST /app/recherches).
     */
    public function chercher(Request $request, Moteur $moteur): JsonResponse
    {
        $mode = $request->input('mode');
        if (! is_string($mode) || ! in_array($mode, ['exact', 'bruit', 'page'], true)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_UNKNOWN_MODE',
                    'champ' => 'mode',
                    'message' => 'Le mode doit être exact, bruit ou page.',
                ]],
            ], 422);
        }

        if (! $request->has('texte') || $request->input('texte') === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_EMPTY_QUERY',
                    'champ' => 'texte',
                    'message' => 'Le texte recherché est vide.',
                ]],
            ], 422);
        }

        $texteBrut = (string) $request->input('texte');
        $texteNormalise = NormaliseurTexte::normaliser($texteBrut, $mode);

        if ($texteNormalise === '') {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_EMPTY_QUERY',
                    'champ' => 'texte',
                    'message' => 'Le texte recherché est vide.',
                ]],
            ], 422);
        }

        $longueur = mb_strlen($texteNormalise, 'UTF-8');

        if ($mode === 'page') {
            if ($longueur !== Moteur::LONGUEUR_PAGE) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PAGE_LENGTH',
                        'champ' => 'texte',
                        'message' => 'Le mode page exige exactement 3 200 caractères.',
                    ]],
                ], 422);
            }
        } else {
            if ($longueur > Moteur::LONGUEUR_PAGE) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_TEXT_TOO_LONG',
                        'champ' => 'texte',
                        'message' => 'Le texte recherché ne peut pas dépasser 3 200 caractères.',
                    ]],
                ], 422);
            }
        }

        $adresse = $moteur->chercher($texteNormalise, $mode);

        /** @var User|null $user */
        $user = $request->user('sanctum');
        if ($user !== null) {
            Recherche::create([
                'utilisateur_id' => $user->id,
                'texte' => $texteNormalise,
                'mode' => $mode,
                'portee' => 'locale',
            ]);
        }

        ActiviteJour::enregistrerRecherche();

        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'texte_normalise' => $texteNormalise,
            'mode' => $mode,
            'adresse' => $adresse,
        ]);
    }

    /**
     * M8 : Mes recherches passées (route GET /app/moi/recherches).
     */
    public function historique(Request $request): JsonResponse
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

        $query = Recherche::where('utilisateur_id', $user->id)->orderByDesc('created_at');
        $total = $query->count();
        $recherches = $query->skip(($lot - 1) * $taille)->take($taille)->get();

        $elements = $recherches->map(fn (Recherche $r): array => [
            'id' => (string) $r->id,
            'texte' => $r->texte,
            'mode' => $r->mode,
            'portee' => $r->portee,
            'cree_le' => $r->created_at->toIso8601String(),
        ])->values()->all();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * M8 : Vider mon historique (route DELETE /app/moi/recherches).
     */
    public function vider(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        Recherche::where('utilisateur_id', $user->id)->delete();

        return response()->noContent();
    }

    /**
     * M8 : Effacer une recherche (route DELETE /app/moi/recherches/{id}).
     */
    public function supprimer(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $recherche = Recherche::where('id', $id)->where('utilisateur_id', $user->id)->first();
        if ($recherche === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'id',
                    'message' => 'Recherche introuvable dans votre historique.',
                ]],
            ], 404);
        }

        $recherche->delete();

        return response()->noContent();
    }
}
