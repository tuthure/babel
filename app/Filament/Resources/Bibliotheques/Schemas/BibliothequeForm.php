<?php

namespace App\Filament\Resources\Bibliotheques\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class BibliothequeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('identifiant')
                    ->label('Identifiant')
                    ->required(),
                TextInput::make('nom')
                    ->label('Nom')
                    ->required(),
                Textarea::make('description')
                    ->label('Description')
                    ->columnSpanFull(),
                TextInput::make('url_actuelle')
                    ->label('URL API'),
                TextInput::make('application_web')
                    ->label('Application web'),
                Toggle::make('est_locale')
                    ->label('Bibliothèque locale')
                    ->required(),
                TextInput::make('etat')
                    ->label('État')
                    ->required()
                    ->default('inconnu'),
                TextInput::make('echecs_consecutifs')
                    ->label('Échecs consécutifs')
                    ->required()
                    ->numeric()
                    ->default(0),
                DateTimePicker::make('dernier_contact_le')
                    ->label('Dernier contact le'),
                DateTimePicker::make('vue_annuaire_le')
                    ->label("Vue par l'annuaire le"),
                TextInput::make('empreinte_cle')
                    ->label('Empreinte de clé'),
                DateTimePicker::make('cle_changee_le')
                    ->label('Clé changée le'),
            ]);
    }
}
