<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bibliotheques\Pages;

use App\Filament\Resources\Bibliotheques\BibliothequeResource;
use App\Services\SynchroniseurAnnuaire;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListBibliotheques extends ListRecords
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('synchroniserAnnuaire')
                ->label("Synchroniser l'annuaire")
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('info')
                ->action(function (SynchroniseurAnnuaire $synchroniseur): void {
                    $resultat = $synchroniseur->annoncer();

                    if ($resultat['ok']) {
                        Notification::make()
                            ->title("Annonce réussie ({$resultat['total']} pair(s), {$resultat['en_ligne']} en ligne)")
                            ->success()
                            ->send();

                        return;
                    }

                    $pairs = $synchroniseur->recupererPairs();
                    if ($pairs['ok']) {
                        Notification::make()
                            ->title("Pairs synchronisés ({$pairs['total']} pair(s), {$pairs['en_ligne']} en ligne)")
                            ->body("Note : annonce complète impossible ({$resultat['erreur']}).")
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title("Échec de la synchronisation avec l'annuaire")
                        ->body($pairs['erreur'] ?? $resultat['erreur'])
                        ->danger()
                        ->send();
                }),

            CreateAction::make(),
        ];
    }
}
