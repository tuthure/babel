<?php

namespace App\Filament\Resources\Signalements\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
                    ->relationship('collection', 'id'),
                Select::make('lien_court_id')
                    ->label('Lien court')
                    ->relationship('lienCourt', 'id'),
                Select::make('auteur_id')
                    ->label('Auteur')
                    ->relationship('auteur', 'id'),
                Textarea::make('motif')
                    ->label('Motif')
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('statut')
                    ->label('Statut')
                    ->required()
                    ->default('en_attente'),
                Select::make('traite_par_id')
                    ->label('Traité par')
                    ->relationship('traitePar', 'id'),
                DateTimePicker::make('traite_le')
                    ->label('Traité le'),
            ]);
    }
}
