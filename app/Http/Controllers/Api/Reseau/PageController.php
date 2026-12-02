<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Services\NormaliseurTexte;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PageController extends Controller
{
    /**
     * B1 / F1 : Lire une page (route GET /pages/{adresse}).
     */
    public function lire(string $adresse, Moteur $moteur): JsonResponse
    {
        $texte = $moteur->lire($adresse);

        return response()->json([
            'bibliotheque' => config('babel.identifiant', 'locale'),
            'adresse' => $adresse,
            'texte' => $texte,
        ]);
    }

    /**
     * B1 : Lire plusieurs pages en un seul appel (route POST /lectures).
     */
    public function lectures(Request $request, Moteur $moteur): JsonResponse
    {
        $request->validate([
            'adresses' => ['required', 'array', 'min:1', 'max:50'],
        ]);

        /** @var array<int, mixed> $adresses */
        $adresses = $request->input('adresses', []);
        $elements = [];

        foreach ($adresses as $index => $adresse) {
            if (! is_string($adresse)) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => "adresses.{$index}",
                        'message' => 'Chaque adresse doit être une chaîne de caractères.',
                    ]],
                ], 422);
            }

            try {
                $texte = $moteur->lire($adresse);
                $elements[] = [
                    'adresse' => $adresse,
                    'texte' => $texte,
                    'erreurs' => null,
                ];
            } catch (ErreurMoteur $e) {
                $elements[] = [
                    'adresse' => $adresse,
                    'texte' => null,
                    'erreurs' => $e->versTableau(),
                ];
            }
        }

        return response()->json([
            'bibliotheque' => config('babel.identifiant', 'locale'),
            'elements' => $elements,
        ]);
    }

    /**
     * B2 / F2 : Chercher un texte (route POST /recherches).
     *
     * Contrôles dans l'ordre strict du contrat :
     * 1. Mode (ERR_UNKNOWN_MODE)
     * 2. Texte vide (ERR_EMPTY_QUERY)
     * 3. Longueur (ERR_TEXT_TOO_LONG ou ERR_INVALID_PAGE_LENGTH)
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
                        'message' => 'En mode page, le texte doit faire exactement 3 200 caractères.',
                    ]],
                ], 422);
            }
        } else {
            if ($longueur > Moteur::LONGUEUR_PAGE) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_TEXT_TOO_LONG',
                        'champ' => 'texte',
                        'message' => 'Le texte recherché dépasse 3 200 caractères.',
                    ]],
                ], 422);
            }
        }

        $adresse = $moteur->chercher($texteNormalise, $mode);

        return response()->json([
            'bibliotheque' => config('babel.identifiant', 'locale'),
            'texte_normalise' => $texteNormalise,
            'mode' => $mode,
            'adresse' => $adresse,
        ]);
    }
}
