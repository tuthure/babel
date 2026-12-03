<?php

declare(strict_types=1);

namespace App\Filament\Resources\TexteBannis\Schemas;

use App\Models\Bibliotheque;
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
                Textarea::make('texte')
                    ->label('Texte')
                    ->required()
                    ->maxLength(3200)
                    ->rows(3)
                    ->columnSpanFull(),
                TextInput::make('empreinte')
                    ->label('Empreinte (SHA-256)')
                    ->placeholder('Calculée automatiquement à l’enregistrement')
                    ->disabled()
                    ->dehydrated(false),
                Textarea::make('motif')
                    ->label('Motif')
                    ->columnSpanFull(),
                Select::make('origine_id')
                    ->label('Origine')
                    ->relationship('origine', 'identifiant')
                    ->default(fn (): int => Bibliotheque::locale()->id)
                    ->required(),
                Select::make('statut')
                    ->label('Statut')
                    ->options([
                        'propose' => 'Proposé',
                        'applique' => 'Appliqué',
                        'suspendu' => 'Suspendu',
                        'rejete' => 'Rejeté',
                    ])
                    ->default('propose')
                    ->required(),
                DateTimePicker::make('decide_le')
                    ->label('Décidé le'),
            ]);
    }
}
