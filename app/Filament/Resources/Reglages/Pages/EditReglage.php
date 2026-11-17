<?php

namespace App\Filament\Resources\Reglages\Pages;

use App\Filament\Resources\Reglages\ReglageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditReglage extends EditRecord
{
    protected static string $resource = ReglageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
