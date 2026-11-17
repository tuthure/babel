<?php

namespace App\Filament\Resources\Bibliotheques\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class BibliothequeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('identifiant')
                    ->required(),
                TextInput::make('nom')
                    ->required(),
                Textarea::make('description')
                    ->columnSpanFull(),
                TextInput::make('url_actuelle'),
                TextInput::make('application_web'),
                Toggle::make('est_locale')
                    ->required(),
                TextInput::make('etat')
                    ->required()
                    ->default('inconnu'),
                TextInput::make('echecs_consecutifs')
                    ->required()
                    ->numeric()
                    ->default(0),
                DateTimePicker::make('dernier_contact_le'),
                DateTimePicker::make('vue_annuaire_le'),
                TextInput::make('empreinte_cle'),
                DateTimePicker::make('cle_changee_le'),
            ]);
    }
}
