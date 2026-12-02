<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Events\RechercheReseauTerminee;
use App\Http\Controllers\Controller;
use App\Jobs\InterrogerPairRecherche;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\User;
use App\Services\NormaliseurTexte;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class RechercheReseauController extends Controller
{
    /**
     * V15 : Lancer une recherche sur tout le réseau (route POST /app/recherches-reseau).
     */
    public function lancer(Request $request, Moteur $moteur): JsonResponse
    {
        $identifiant = $request->input('identifiant');
        if (! is_string($identifiant) || ! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $identifiant)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'identifiant',
                    'message' => 'L\'identifiant doit être un UUID v4 valide.',
                ]],
            ], 422);
        }

        if (Cache::has("recherche_reseau:{$identifiant}")) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'identifiant',
                    'message' => 'Une recherche réseau avec cet identifiant est déjà en cours ou récente.',
                ]],
            ], 409);
        }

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

        // Pairs en ligne (avec URL connue) et hors ligne
        $tousPairs = Bibliotheque::where('est_locale', false)->get();
        $pairsInterroges = $tousPairs->filter(
            fn (Bibliotheque $pair): bool => $pair->etat === 'en_ligne' && filled($pair->url_actuelle)
        );
        $peersEnLigne = $pairsInterroges->pluck('identifiant')->values()->all();
        $peersHorsLigne = $tousPairs
            ->reject(fn (Bibliotheque $pair): bool => $pair->etat === 'en_ligne' && filled($pair->url_actuelle))
            ->pluck('identifiant')
            ->values()
            ->all();

        // Recherche locale
        $adresseLocale = $moteur->chercher($texteNormalise, $mode);
        $locale = [
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'adresse' => $adresseLocale,
        ];

        /** @var User|null $user */
        $user = $request->user('sanctum');
        if ($user !== null) {
            Recherche::create([
                'utilisateur_id' => $user->id,
                'texte' => $texteNormalise,
                'mode' => $mode,
                'portee' => 'reseau',
            ]);
        }

        ActiviteJour::enregistrerRecherche();

        $etat = [
            'identifiant' => $identifiant,
            'texte_normalise' => $texteNormalise,
            'mode' => $mode,
            'etat' => $pairsInterroges->isEmpty() ? 'terminee' : 'en_cours',
            'locale' => $locale,
            'interroges' => $peersEnLigne,
            'absents' => $peersHorsLigne,
            'resultats' => [],
            'lancee_le' => now()->toIso8601String(),
        ];

        Cache::put("recherche_reseau:{$identifiant}", $etat, now()->addMinutes(10));

        if ($pairsInterroges->isEmpty()) {
            RechercheReseauTerminee::dispatch($identifiant, 0, 0, $peersHorsLigne);
        } else {
            foreach ($pairsInterroges as $pair) {
                InterrogerPairRecherche::dispatch($identifiant, $pair->id, $texteNormalise, $mode);
            }
        }

        return response()->json([
            'identifiant' => $identifiant,
            'texte_normalise' => $texteNormalise,
            'mode' => $mode,
            'locale' => $locale,
            'interroges' => $peersEnLigne,
            'absents' => $peersHorsLigne,
            'delai_pair_ms' => 2000,
            'canal' => "recherche-reseau.{$identifiant}",
        ], 202);
    }

    /**
     * V15 : État d'une recherche réseau (route GET /app/recherches-reseau/{identifiant}).
     */
    public function etat(string $identifiant): JsonResponse
    {
        $etat = Cache::get("recherche_reseau:{$identifiant}");

        if ($etat === null) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'identifiant',
                    'message' => 'Recherche réseau introuvable ou expirée.',
                ]],
            ], 404);
        }

        return response()->json($etat, 200);
    }
}
