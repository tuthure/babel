<?php

namespace App\Filament\Resources\TexteBannis\Pages;

use App\Filament\Resources\TexteBannis\TexteBanniResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTexteBannis extends ListRecords
{
    protected static string $resource = TexteBanniResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
