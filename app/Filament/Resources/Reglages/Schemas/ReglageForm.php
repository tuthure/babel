<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reglages\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ReglageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('cle')
                    ->label('Clé')
                    ->required()
                    ->maxLength(100),
                Textarea::make('valeur')
                    ->label('Valeur')
                    ->required()
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }
}
