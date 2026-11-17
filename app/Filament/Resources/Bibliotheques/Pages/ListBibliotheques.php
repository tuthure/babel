<?php

namespace App\Filament\Resources\Bibliotheques\Pages;

use App\Filament\Resources\Bibliotheques\BibliothequeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBibliotheques extends ListRecords
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
