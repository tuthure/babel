<?php

namespace App\Filament\Resources\Signalements\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class SignalementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('annotation_id')
                    ->relationship('annotation', 'id'),
                Select::make('collection_id')
                    ->relationship('collection', 'id'),
                Select::make('lien_court_id')
                    ->relationship('lienCourt', 'id'),
                Select::make('auteur_id')
                    ->relationship('auteur', 'id'),
                Textarea::make('motif')
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('statut')
                    ->required()
                    ->default('en_attente'),
                Select::make('traite_par_id')
                    ->relationship('traitePar', 'id'),
                DateTimePicker::make('traite_le'),
            ]);
    }
}
