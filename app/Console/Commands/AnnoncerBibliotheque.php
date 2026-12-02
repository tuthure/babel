<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Bibliotheque;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

#[Signature('babel:annoncer {--url= : URL publique du serveur à annoncer (par défaut APP_URL)}')]
#[Description("Annonce la bibliothèque auprès de l'annuaire du réseau et synchronise les pairs")]
final class AnnoncerBibliotheque extends Command
{
    /**
     * Annonce la bibliothèque à l'annuaire et met à jour la liste des pairs.
     */
    public function handle(): int
    {
        $annuaire = rtrim((string) config('babel.annuaire', ''), '/');
        $secret = (string) config('babel.secret_annonce', '');
        $urlOption = $this->option('url');
        $urlBrute = is_string($urlOption) && $urlOption !== ''
            ? $urlOption
            : (string) config('app.url', '');
        $url = $this->normaliserUrl($urlBrute);

        if ($annuaire === '') {
            $this->error("L'URL de l'annuaire (BABEL_ANNUAIRE) n'est pas configurée.");

            return self::FAILURE;
        }

        if ($secret === '') {
            $this->error("Le secret d'annonce (BABEL_SECRET_ANNONCE) n'est pas configuré.");

            return self::FAILURE;
        }

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            $this->error("L'URL publique à annoncer est invalide : {$urlBrute}");

            return self::FAILURE;
        }

        try {
            $reponse = Http::withToken($secret)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post("{$annuaire}/api/v1/annonce", [
                    'url' => $url,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning("Impossible de joindre l'annuaire Babel.", [
                'annuaire' => $annuaire,
                'message' => $exception->getMessage(),
            ]);
            $this->error("Impossible de joindre l'annuaire : {$exception->getMessage()}");

            return self::FAILURE;
        }

        if (! $reponse->successful()) {
            /** @var array<int, array{code?: string, champ?: string|null, message?: string}> $erreurs */
            $erreurs = is_array($reponse->json('erreurs')) ? $reponse->json('erreurs') : [];
            $details = collect($erreurs)
                ->map(fn (array $erreur): string => trim(($erreur['code'] ?? 'ERR').' : '.($erreur['message'] ?? '')))
                ->filter()
                ->implode(' | ');

            Log::warning("Échec de l'annonce auprès de l'annuaire Babel.", [
                'statut' => $reponse->status(),
                'url' => $url,
                'erreurs' => $erreurs,
            ]);

            $message = $details !== '' ? $details : "HTTP {$reponse->status()}";
            $this->error("Annonce refusée par l'annuaire ({$reponse->status()}) : {$message}");

            return self::FAILURE;
        }

        /** @var array<string, mixed> $donnees */
        $donnees = is_array($reponse->json()) ? $reponse->json() : [];

        $locale = $this->synchroniserLocale(
            is_array($donnees['bibliotheque'] ?? null) ? $donnees['bibliotheque'] : [],
            $url,
        );

        /** @var array<int, array<string, mixed>> $pairs */
        $pairs = is_array($donnees['pairs'] ?? null) ? $donnees['pairs'] : [];
        $stats = $this->synchroniserPairs($pairs, $locale->identifiant);

        /** @var array<int, mixed> $avertissements */
        $avertissements = is_array($donnees['avertissements'] ?? null) ? $donnees['avertissements'] : [];
        foreach ($avertissements as $avertissement) {
            $texte = is_string($avertissement)
                ? $avertissement
                : (string) json_encode($avertissement, JSON_UNESCAPED_UNICODE);
            $this->warn("Avertissement annuaire : {$texte}");
        }

        if ($avertissements !== []) {
            Log::warning("L'annuaire a retourné des avertissements lors de l'annonce.", [
                'avertissements' => $avertissements,
            ]);
        }

        $this->info("Annonce réussie ({$url}) : {$stats['total']} pair(s) synchronisé(s), {$stats['en_ligne']} en ligne.");

        return self::SUCCESS;
    }

    /**
     * Retire la barre finale et un éventuel suffixe /api/v1.
     */
    private function normaliserUrl(string $url): string
    {
        $nettoyee = rtrim(trim($url), '/');

        return (string) preg_replace('#/api/v1$#i', '', $nettoyee);
    }

    /**
     * Met à jour la fiche locale à partir de la réponse de l'annuaire.
     *
     * @param  array<string, mixed>  $biblioData
     */
    private function synchroniserLocale(array $biblioData, string $url): Bibliotheque
    {
        $locale = Bibliotheque::locale();

        $identifiant = is_string($biblioData['identifiant'] ?? null) && $biblioData['identifiant'] !== ''
            ? $biblioData['identifiant']
            : (string) config('babel.identifiant', $locale->identifiant);

        $nom = is_string($biblioData['nom'] ?? null) && $biblioData['nom'] !== ''
            ? $biblioData['nom']
            : (string) config('babel.nom', $locale->nom);

        $urlVerifiee = is_string($biblioData['url'] ?? null) && $biblioData['url'] !== ''
            ? rtrim($biblioData['url'], '/')
            : $url;

        $empreinte = is_string($biblioData['empreinte_cle'] ?? null) && $biblioData['empreinte_cle'] !== ''
            ? $biblioData['empreinte_cle']
            : $locale->empreinte_cle;

        $vueAnnuaireLe = $this->parserDate($biblioData['derniere_annonce_le'] ?? null) ?? now();

        $locale->update([
            'identifiant' => $identifiant,
            'nom' => $nom,
            'description' => (string) config('babel.description', $locale->description ?? ''),
            'url_actuelle' => $urlVerifiee,
            'application_web' => (string) config('babel.application_web', $locale->application_web ?? ''),
            'etat' => 'en_ligne',
            'vue_annuaire_le' => $vueAnnuaireLe,
            'empreinte_cle' => $empreinte,
        ]);

        return $locale;
    }

    /**
     * Synchronise les bibliothèques paires retournées par l'annuaire (détection de changement de clé incluse).
     *
     * @param  array<int, array<string, mixed>>  $pairs
     * @return array{total: int, en_ligne: int}
     */
    private function synchroniserPairs(array $pairs, string $identifiantLocal): array
    {
        $identifiants = collect($pairs)
            ->pluck('identifiant')
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '' && $id !== $identifiantLocal)
            ->values()
            ->all();

        /** @var Collection<string, Bibliotheque> $existantes */
        $existantes = Bibliotheque::whereIn('identifiant', $identifiants)
            ->get()
            ->keyBy('identifiant');

        $total = 0;
        $enLigneTotal = 0;

        foreach ($pairs as $pair) {
            if (! is_array($pair)) {
                continue;
            }

            $identifiant = $pair['identifiant'] ?? null;
            if (! is_string($identifiant) || $identifiant === '' || $identifiant === $identifiantLocal) {
                continue;
            }

            $existante = $existantes->get($identifiant);
            if ($existante !== null && $existante->est_locale) {
                continue;
            }

            $enLigne = (bool) ($pair['en_ligne'] ?? false);
            $nouvelleEmpreinte = is_string($pair['empreinte_cle'] ?? null) && $pair['empreinte_cle'] !== ''
                ? $pair['empreinte_cle']
                : null;

            $cleChangeeLe = $existante?->cle_changee_le;
            if (
                $existante !== null
                && $existante->empreinte_cle !== null
                && $nouvelleEmpreinte !== null
                && $existante->empreinte_cle !== $nouvelleEmpreinte
            ) {
                $cleChangeeLe = now();
                Log::warning('Changement de clé détecté pour une bibliothèque pair.', [
                    'identifiant' => $identifiant,
                ]);
            }

            $urlActuelle = is_string($pair['url'] ?? null) && $pair['url'] !== ''
                ? rtrim($pair['url'], '/')
                : $existante?->url_actuelle;

            Bibliotheque::updateOrCreate(
                ['identifiant' => $identifiant],
                [
                    'nom' => is_string($pair['nom'] ?? null) && $pair['nom'] !== '' ? $pair['nom'] : $identifiant,
                    'url_actuelle' => $urlActuelle,
                    'est_locale' => false,
                    'etat' => $enLigne ? 'en_ligne' : 'hors_ligne',
                    'echecs_consecutifs' => $enLigne ? 0 : ($existante?->echecs_consecutifs ?? 0),
                    'vue_annuaire_le' => $this->parserDate($pair['derniere_annonce_le'] ?? null) ?? $existante?->vue_annuaire_le,
                    'empreinte_cle' => $nouvelleEmpreinte ?? $existante?->empreinte_cle,
                    'cle_changee_le' => $cleChangeeLe,
                ],
            );

            $total++;
            if ($enLigne) {
                $enLigneTotal++;
            }
        }

        return [
            'total' => $total,
            'en_ligne' => $enLigneTotal,
        ];
    }

    private function parserDate(mixed $valeur): ?Carbon
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }

        try {
            return Carbon::parse($valeur);
        } catch (\Throwable) {
            return null;
        }
    }
}
