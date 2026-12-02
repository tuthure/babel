<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\RechercheReseauResultat;
use App\Events\RechercheReseauTerminee;
use App\Models\Bibliotheque;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class InterrogerPairRecherche implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 10;

    public function __construct(
        public readonly string $identifiantRecherche,
        public readonly int $bibliothequeId,
        public readonly string $texteNormalise,
        public readonly string $mode,
    ) {}

    /**
     * Appelle POST /api/v1/recherches chez un pair, met à jour le cache et diffuse les événements temps réel.
     */
    public function handle(): void
    {
        $pair = Bibliotheque::find($this->bibliothequeId);
        if ($pair === null) {
            return;
        }

        $resultat = $this->interrogerPair($pair);
        $cleCache = "recherche_reseau:{$this->identifiantRecherche}";

        $termineeData = null;

        Cache::lock("lock:recherche_reseau:{$this->identifiantRecherche}", 10)->block(5, function () use ($cleCache, $resultat, &$termineeData): void {
            /** @var array<string, mixed>|null $etat */
            $etat = Cache::get($cleCache);
            if (! is_array($etat)) {
                return;
            }

            /** @var array<int, array<string, mixed>> $resultats */
            $resultats = is_array($etat['resultats'] ?? null) ? $etat['resultats'] : [];
            $resultats[] = $resultat;
            $etat['resultats'] = $resultats;

            /** @var array<int, string> $interroges */
            $interroges = is_array($etat['interroges'] ?? null) ? $etat['interroges'] : [];
            /** @var array<int, string> $absentsInitiaux */
            $absentsInitiaux = is_array($etat['absents'] ?? null) ? $etat['absents'] : [];

            $tousRecus = count($resultats) >= count($interroges);
            if ($tousRecus) {
                $etat['etat'] = 'terminee';
                $ontRepondu = collect($resultats)
                    ->where('statut', 'trouve')
                    ->count();

                $nonRepondus = collect($resultats)
                    ->where('statut', '!=', 'trouve')
                    ->pluck('bibliotheque')
                    ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
                    ->all();

                $termineeData = [
                    'interroges' => count($interroges),
                    'ont_repondu' => $ontRepondu,
                    'absents' => array_values(array_unique([...$absentsInitiaux, ...$nonRepondus])),
                ];
            }

            Cache::put($cleCache, $etat, now()->addMinutes(10));
        });

        RechercheReseauResultat::dispatch($this->identifiantRecherche, $resultat);

        if ($termineeData !== null) {
            RechercheReseauTerminee::dispatch(
                $this->identifiantRecherche,
                $termineeData['interroges'],
                $termineeData['ont_repondu'],
                $termineeData['absents'],
            );
        }
    }

    /**
     * @return array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}
     */
    private function interrogerPair(Bibliotheque $pair): array
    {
        $urlBase = rtrim((string) $pair->url_actuelle, '/');
        $recuLe = now()->toIso8601String();

        if ($urlBase === '') {
            $this->enregistrerEchec($pair);

            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'sans_reponse',
                'adresse' => null,
                'texte_normalise' => null,
                'recu_le' => $recuLe,
            ];
        }

        try {
            $reponse = Http::connectTimeout(1.5)
                ->timeout(2.0)
                ->acceptJson()
                ->post("{$urlBase}/api/v1/recherches", [
                    'texte' => $this->texteNormalise,
                    'mode' => $this->mode,
                ]);
        } catch (\Throwable) {
            $this->enregistrerEchec($pair);

            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'sans_reponse',
                'adresse' => null,
                'texte_normalise' => null,
                'recu_le' => $recuLe,
            ];
        }

        if ($reponse->status() === 429) {
            // Un 429 signale un pair occupé mais n'est pas compté comme un échec (contrat V15).
            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'occupe',
                'adresse' => null,
                'texte_normalise' => null,
                'recu_le' => $recuLe,
            ];
        }

        $donnees = $reponse->json();
        if (
            $reponse->successful()
            && is_array($donnees)
            && is_string($donnees['adresse'] ?? null)
            && $donnees['adresse'] !== ''
            && is_string($donnees['texte_normalise'] ?? null)
        ) {
            $pair->update([
                'etat' => 'en_ligne',
                'echecs_consecutifs' => 0,
                'dernier_contact_le' => now(),
            ]);

            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'trouve',
                'adresse' => $donnees['adresse'],
                'texte_normalise' => $donnees['texte_normalise'],
                'recu_le' => $recuLe,
            ];
        }

        $this->enregistrerEchec($pair);

        return [
            'bibliotheque' => $pair->identifiant,
            'statut' => 'sans_reponse',
            'adresse' => null,
            'texte_normalise' => null,
            'recu_le' => $recuLe,
        ];
    }

    private function enregistrerEchec(Bibliotheque $pair): void
    {
        $echecs = $pair->echecs_consecutifs + 1;

        $pair->update([
            'echecs_consecutifs' => $echecs,
            'etat' => $echecs >= 3 ? 'hors_ligne' : $pair->etat,
        ]);
    }
}
