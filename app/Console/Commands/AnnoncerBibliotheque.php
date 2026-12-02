<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SynchroniseurAnnuaire;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('babel:annoncer {--url= : URL publique du serveur à annoncer (par défaut ngrok actif ou APP_URL)}')]
#[Description("Annonce la bibliothèque auprès de l'annuaire du réseau et synchronise les pairs")]
final class AnnoncerBibliotheque extends Command
{
    /**
     * Annonce la bibliothèque à l'annuaire et met à jour la liste des pairs.
     */
    public function handle(SynchroniseurAnnuaire $synchroniseur): int
    {
        $urlOption = $this->option('url');
        $urlExplicite = is_string($urlOption) && $urlOption !== '' ? $urlOption : null;

        $resultat = $synchroniseur->annoncer($urlExplicite);

        if (! $resultat['ok']) {
            $this->error($resultat['erreur'] ?? "Échec de l'annonce auprès de l'annuaire.");

            return self::FAILURE;
        }

        foreach ($resultat['avertissements'] as $avertissement) {
            $this->warn("Avertissement annuaire : {$avertissement}");
        }

        $this->info("Annonce réussie ({$resultat['url']}) : {$resultat['total']} pair(s) synchronisé(s), {$resultat['en_ligne']} en ligne.");

        return self::SUCCESS;
    }
}
