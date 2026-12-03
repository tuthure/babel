<?php

declare(strict_types=1);

namespace App\Filament\Resources\Signalements\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class SignalementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('annotation_id')
                    ->label('Annotation')
                    ->relationship('annotation', 'id'),
                Select::make('collection_id')
                    ->label('Collection')
                    ->relationship('collection', 'nom'),
                Select::make('lien_court_id')
                    ->label('Lien court')
                    ->relationship('lienCourt', 'slug'),
                Select::make('auteur_id')
                    ->label('Auteur')
                    ->relationship('auteur', 'pseudo'),
                Textarea::make('motif')
                    ->label('Motif')
                    ->required()
                    ->columnSpanFull(),
                Select::make('statut')
                    ->label('Statut')
                    ->options([
                        'en_attente' => 'En attente',
                        'traite' => 'Traité',
                        'rejete' => 'Rejeté',
                    ])
                    ->default('en_attente')
                    ->required(),
                Select::make('traite_par_id')
                    ->label('Traité par')
                    ->relationship('traitePar', 'pseudo'),
                DateTimePicker::make('traite_le')
                    ->label('Traité le'),
            ]);
    }
}
