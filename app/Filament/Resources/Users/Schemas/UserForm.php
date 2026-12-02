<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('pseudo')
                    ->label('Pseudo')
                    ->required(),
                TextInput::make('email')
                    ->label('Adresse email')
                    ->email()
                    ->required(),
                DateTimePicker::make('email_verified_at')
                    ->label('Email vérifié le'),
                TextInput::make('password')
                    ->label('Mot de passe')
                    ->password()
                    ->required(),
                TextInput::make('role')
                    ->label('Rôle')
                    ->required()
                    ->default('membre'),
                DateTimePicker::make('suspendu_le')
                    ->label('Suspendu le'),
                DateTimePicker::make('derniere_connexion_le')
                    ->label('Dernière connexion le'),
            ]);
    }
}
