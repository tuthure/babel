<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $jour = now()->toDateString();
        $activite = ActiviteJour::where('jour', $jour)->first();

        return [
            Stat::make('Membres', (string) User::count())
                ->description('Comptes inscrits')
                ->descriptionIcon('heroicon-m-users')
                ->color('primary'),

            Stat::make('Signalements en attente', (string) Signalement::where('statut', 'en_attente')->count())
                ->description('Contenus à modérer')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color('danger'),

            Stat::make('Recherches du jour', (string) ($activite?->recherches ?? 0))
                ->description("Aujourd'hui ({$jour})")
                ->descriptionIcon('heroicon-m-magnifying-glass')
                ->color('success'),

            Stat::make('Lectures du jour', (string) ($activite?->pages_lues ?? 0))
                ->description('Pages consultées')
                ->descriptionIcon('heroicon-m-book-open')
                ->color('info'),

            Stat::make('Textes bannis', (string) TexteBanni::whereNotNull('applique_le')->count())
                ->description('Filtres actifs')
                ->descriptionIcon('heroicon-m-shield-exclamation')
                ->color('warning'),

            Stat::make('Bibliothèques réseau', (string) Bibliotheque::where('etat', 'en_ligne')->count())
                ->description('Pairs en ligne')
                ->descriptionIcon('heroicon-m-globe-alt')
                ->color('success'),
        ];
    }
}
