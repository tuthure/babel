<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SynchroniseurAnnuaire;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('babel:relever-bannis')]
#[Description('Relève les textes bannis publiés par les bibliothèques paires en ligne (A7)')]
final class ReleverTextesBannis extends Command
{
    public function handle(SynchroniseurAnnuaire $synchroniseur): int
    {
        $stats = $synchroniseur->releverTextesBannisPairs();

        $this->info(
            "Relevé terminé : {$stats['pairs_interroges']} pair(s) interrogé(s), {$stats['ajoutes']} nouveau(x) texte(s) importé(s)."
        );

        return self::SUCCESS;
    }
}
