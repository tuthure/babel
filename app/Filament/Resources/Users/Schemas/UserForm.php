<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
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
                    ->required()
                    ->maxLength(30),
                TextInput::make('email')
                    ->label('Adresse email')
                    ->email()
                    ->required(),
                DateTimePicker::make('email_verified_at')
                    ->label('Email vérifié le'),
                TextInput::make('password')
                    ->label('Mot de passe')
                    ->password()
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->minLength(8),
                Select::make('role')
                    ->label('Rôle')
                    ->options([
                        'membre' => 'Membre',
                        'admin' => 'Administrateur',
                    ])
                    ->default('membre')
                    ->required(),
                DateTimePicker::make('suspendu_le')
                    ->label('Suspendu le'),
                DateTimePicker::make('derniere_connexion_le')
                    ->label('Dernière connexion le'),
            ]);
    }
}
