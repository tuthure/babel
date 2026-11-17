<?php

namespace App\Filament\Resources\Bibliotheques\Pages;

use App\Filament\Resources\Bibliotheques\BibliothequeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBibliotheque extends EditRecord
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
