<?php

namespace App\Filament\Resources\TexteBannis\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class TexteBanniForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('texte')
                    ->required(),
                TextInput::make('empreinte')
                    ->required(),
                Textarea::make('motif')
                    ->columnSpanFull(),
                Select::make('origine_id')
                    ->relationship('origine', 'id')
                    ->required(),
                TextInput::make('statut')
                    ->required()
                    ->default('propose'),
                DateTimePicker::make('decide_le'),
            ]);
    }
}
