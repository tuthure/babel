<?php

namespace App\Filament\Resources\Reglages\Pages;

use App\Filament\Resources\Reglages\ReglageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReglages extends ListRecords
{
    protected static string $resource = ReglageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
