<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Bibliotheque;
use App\Models\Reglage;
use Babel\Moteur\Interne\Constantes;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

final class InfosController extends Controller
{
    /**
     * V20, A8 : Configuration et informations de la bibliothèque (route GET /app/infos).
     */
    public function __invoke(Moteur $moteur): JsonResponse
    {
        $locale = Bibliotheque::locale();
        $inscriptionsOuvertes = Reglage::lire('inscriptions_ouvertes', '1') === '1';
        $dureeLienVisiteur = (int) Reglage::lire('duree_lien_visiteur_jours', '30');

        $reverbKey = config('broadcasting.default') === 'reverb'
            ? config('broadcasting.connections.reverb.key')
            : null;
        $tempsReel = is_string($reverbKey) && $reverbKey !== '' ? [
            'protocole' => 'pusher',
            'cle' => $reverbKey,
            'hote' => (string) (config('broadcasting.connections.reverb.options.host') ?: 'localhost'),
            'port' => (int) (config('broadcasting.connections.reverb.options.port') ?: 8080),
            'tls' => (bool) config('broadcasting.connections.reverb.options.useTLS', false),
        ] : null;

        return response()->json([
            'identifiant' => $locale->identifiant,
            'nom' => $locale->nom,
            'description' => $locale->description ?? '',
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('babel.contrat', '1.1.0'),
            'application_web' => $locale->application_web ?? config('babel.application_web', 'http://localhost:4200'),
            'inscriptions_ouvertes' => $inscriptionsOuvertes,
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                'dernier_hexagone' => gmp_strval(Constantes::get()->hexagoneMax, 36),
            ],
            'limites' => [
                'taille_lot_max' => 50,
                'annotation_max' => 2000,
                'motif_signalement_max' => 500,
                'nom_collection_max' => 100,
                'description_collection_max' => 1000,
                'pseudo_max' => 30,
                'mot_de_passe_min' => 8,
                'duree_lien_visiteur_jours' => $dureeLienVisiteur,
                'import_max_octets' => 10485760,
            ],
            'reseau' => [
                'delai_pair_ms' => 2000,
            ],
            'temps_reel' => $tempsReel,
        ]);
    }
}
