<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class SynchroniseurAnnuaire
{
    /**
     * Annonce la bibliothèque auprès de l'annuaire (POST /api/v1/annonce) et synchronise les pairs.
     *
     * @return array{ok: bool, url: ?string, total: int, en_ligne: int, avertissements: array<int, string>, erreur: ?string}
     */
    public function annoncer(?string $urlExplicite = null): array
    {
        $annuaire = rtrim((string) config('babel.annuaire', ''), '/');
        $secret = (string) config('babel.secret_annonce', '');

        if ($annuaire === '' || $secret === '') {
            return [
                'ok' => false,
                'url' => null,
                'total' => 0,
                'en_ligne' => 0,
                'avertissements' => [],
                'erreur' => "BABEL_ANNUAIRE ou BABEL_SECRET_ANNONCE n'est pas configuré.",
            ];
        }

        $url = $this->resoudreUrlPublique($urlExplicite);
        if ($url === null) {
            return [
                'ok' => false,
                'url' => null,
                'total' => 0,
                'en_ligne' => 0,
                'avertissements' => [],
                'erreur' => "Aucune URL publique détectée (APP_URL est local et aucun tunnel ngrok actif n'a été trouvé).",
            ];
        }

        try {
            $reponse = Http::withToken($secret)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post("{$annuaire}/api/v1/annonce", ['url' => $url]);
        } catch (ConnectionException $exception) {
            Log::warning("Impossible de joindre l'annuaire Babel.", [
                'annuaire' => $annuaire,
                'message' => $exception->getMessage(),
            ]);

            return [
                'ok' => false,
                'url' => $url,
                'total' => 0,
                'en_ligne' => 0,
                'avertissements' => [],
                'erreur' => "Impossible de joindre l'annuaire : {$exception->getMessage()}",
            ];
        }

        if (! $reponse->successful()) {
            $erreur = $this->extraireMessageErreur($reponse);
            Log::warning("Échec de l'annonce auprès de l'annuaire Babel.", [
                'statut' => $reponse->status(),
                'url' => $url,
                'erreur' => $erreur,
            ]);

            return [
                'ok' => false,
                'url' => $url,
                'total' => 0,
                'en_ligne' => 0,
                'avertissements' => [],
                'erreur' => "Annonce refusée par l'annuaire ({$reponse->status()}) : {$erreur}",
            ];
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

        /** @var array<int, string> $avertissements */
        $avertissements = collect(is_array($donnees['avertissements'] ?? null) ? $donnees['avertissements'] : [])
            ->map(fn (mixed $item): string => is_string($item) ? $item : (string) json_encode($item, JSON_UNESCAPED_UNICODE))
            ->values()
            ->all();

        if ($avertissements !== []) {
            Log::warning("L'annuaire a retourné des avertissements lors de l'annonce.", [
                'avertissements' => $avertissements,
            ]);
        }

        return [
            'ok' => true,
            'url' => $url,
            'total' => $stats['total'],
            'en_ligne' => $stats['en_ligne'],
            'avertissements' => $avertissements,
            'erreur' => null,
        ];
    }

    /**
     * Récupère uniquement la liste des pairs (GET /api/v1/pairs), sans nécessiter d'URL publique.
     *
     * @return array{ok: bool, total: int, en_ligne: int, erreur: ?string}
     */
    public function recupererPairs(): array
    {
        $annuaire = rtrim((string) config('babel.annuaire', ''), '/');
        $secret = (string) config('babel.secret_annonce', '');

        if ($annuaire === '' || $secret === '') {
            return [
                'ok' => false,
                'total' => 0,
                'en_ligne' => 0,
                'erreur' => "BABEL_ANNUAIRE ou BABEL_SECRET_ANNONCE n'est pas configuré.",
            ];
        }

        try {
            $reponse = Http::withToken($secret)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get("{$annuaire}/api/v1/pairs");
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'total' => 0,
                'en_ligne' => 0,
                'erreur' => "Impossible de joindre l'annuaire : {$exception->getMessage()}",
            ];
        }

        if (! $reponse->successful()) {
            return [
                'ok' => false,
                'total' => 0,
                'en_ligne' => 0,
                'erreur' => "Erreur de l'annuaire ({$reponse->status()}) : {$this->extraireMessageErreur($reponse)}",
            ];
        }

        $locale = Bibliotheque::locale();

        /** @var array<int, array<string, mixed>> $pairs */
        $pairs = is_array($reponse->json('pairs')) ? $reponse->json('pairs') : [];
        $stats = $this->synchroniserPairs($pairs, $locale->identifiant);

        return [
            'ok' => true,
            'total' => $stats['total'],
            'en_ligne' => $stats['en_ligne'],
            'erreur' => null,
        ];
    }

    /**
     * A7 : Relève les textes bannis chez les pairs en ligne (GET /api/v1/textes-bannis)
     * et les importe au statut `propose` (sans jamais les republier).
     *
     * @return array{pairs_interroges: int, ajoutes: int}
     */
    public function releverTextesBannisPairs(): array
    {
        $jetonReseau = (string) config('babel.network_token', '');
        if ($jetonReseau === '') {
            return ['pairs_interroges' => 0, 'ajoutes' => 0];
        }

        $pairs = Bibliotheque::where('est_locale', false)
            ->where('etat', 'en_ligne')
            ->whereNotNull('url_actuelle')
            ->get();

        $ajoutes = 0;
        $interroges = 0;

        foreach ($pairs as $pair) {
            $urlBase = rtrim((string) $pair->url_actuelle, '/');
            if ($urlBase === '') {
                continue;
            }

            $interroges++;

            try {
                $reponse = Http::withToken($jetonReseau)
                    ->acceptJson()
                    ->connectTimeout(1.5)
                    ->timeout(2.0)
                    ->get("{$urlBase}/api/v1/textes-bannis");
            } catch (\Throwable) {
                continue;
            }

            if (! $reponse->successful()) {
                continue;
            }

            $elements = $reponse->json('elements');
            if (! is_array($elements)) {
                continue;
            }

            foreach ($elements as $element) {
                if (! is_array($element)) {
                    continue;
                }

                $texte = $element['texte'] ?? null;
                if (! is_string($texte) || $texte === '') {
                    continue;
                }

                $texteNormalise = NormaliseurTexte::normaliser($texte, 'exact');
                if ($texteNormalise === '') {
                    continue;
                }

                $empreinte = TexteBanni::hacher($texteNormalise);
                if (TexteBanni::where('empreinte', $empreinte)->exists()) {
                    continue;
                }

                $motif = is_string($element['motif'] ?? null) ? $element['motif'] : null;

                TexteBanni::create([
                    'texte' => $texteNormalise,
                    'empreinte' => $empreinte,
                    'motif' => $motif,
                    'origine_id' => $pair->id,
                    'statut' => 'propose',
                ]);

                $ajoutes++;
            }
        }

        return [
            'pairs_interroges' => $interroges,
            'ajoutes' => $ajoutes,
        ];
    }

    /**
     * Détermine l'URL publique à annoncer : option explicite, tunnel ngrok actif, ou APP_URL si public.
     */
    public function resoudreUrlPublique(?string $urlExplicite = null): ?string
    {
        if (is_string($urlExplicite) && trim($urlExplicite) !== '') {
            $normalisee = $this->normaliserUrl($urlExplicite);

            return filter_var($normalisee, FILTER_VALIDATE_URL) !== false ? $normalisee : null;
        }

        $urlNgrok = $this->detecterUrlNgrok();
        if ($urlNgrok !== null) {
            return $urlNgrok;
        }

        $appUrl = $this->normaliserUrl((string) config('app.url', ''));
        if ($appUrl === '' || filter_var($appUrl, FILTER_VALIDATE_URL) === false || $this->estAdresseLocale($appUrl)) {
            return null;
        }

        return $appUrl;
    }

    private function detecterUrlNgrok(): ?string
    {
        try {
            $reponse = Http::connectTimeout(1)
                ->timeout(1)
                ->get('http://127.0.0.1:4040/api/tunnels');

            if (! $reponse->successful()) {
                return null;
            }

            /** @var array<int, array<string, mixed>> $tunnels */
            $tunnels = is_array($reponse->json('tunnels')) ? $reponse->json('tunnels') : [];

            foreach ($tunnels as $tunnel) {
                $publicUrl = $tunnel['public_url'] ?? null;
                if (is_string($publicUrl) && str_starts_with($publicUrl, 'https://')) {
                    return $this->normaliserUrl($publicUrl);
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function estAdresseLocale(string $url): bool
    {
        $hote = (string) parse_url($url, PHP_URL_HOST);

        return in_array(strtolower($hote), ['localhost', '127.0.0.1', '::1', ''], true);
    }

    private function normaliserUrl(string $url): string
    {
        $nettoyee = rtrim(trim($url), '/');

        return (string) preg_replace('#/api/v1$#i', '', $nettoyee);
    }

    private function extraireMessageErreur(Response $reponse): string
    {
        /** @var array<int, array{code?: string, champ?: string|null, message?: string}> $erreurs */
        $erreurs = is_array($reponse->json('erreurs')) ? $reponse->json('erreurs') : [];
        $details = collect($erreurs)
            ->map(fn (array $erreur): string => trim(($erreur['code'] ?? 'ERR').' : '.($erreur['message'] ?? '')))
            ->filter()
            ->implode(' | ');

        return $details !== '' ? $details : "HTTP {$reponse->status()}";
    }

    /**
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
