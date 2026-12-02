<?php

namespace App\Filament\Resources\TexteBannis\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TexteBanniForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('texte')
                    ->label('Texte')
                    ->required(),
                TextInput::make('empreinte')
                    ->label('Empreinte')
                    ->required(),
                Textarea::make('motif')
                    ->label('Motif')
                    ->columnSpanFull(),
                Select::make('origine_id')
                    ->label('Origine')
                    ->relationship('origine', 'id')
                    ->required(),
                TextInput::make('statut')
                    ->label('Statut')
                    ->required()
                    ->default('propose'),
                DateTimePicker::make('decide_le')
                    ->label('Décidé le'),
            ]);
    }
}
