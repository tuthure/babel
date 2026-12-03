<?php

declare(strict_types=1);

namespace App\Filament\Resources\TexteBannis\Pages;

use App\Filament\Resources\TexteBannis\TexteBanniResource;
use App\Models\TexteBanni;
use App\Services\NormaliseurTexte;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTexteBanni extends EditRecord
{
    protected static string $resource = TexteBanniResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $texteNormalise = NormaliseurTexte::normaliser((string) ($data['texte'] ?? ''), 'exact');
        $texteFinal = $texteNormalise !== '' ? $texteNormalise : (string) ($data['texte'] ?? '');

        $data['texte'] = $texteFinal;
        $data['empreinte'] = TexteBanni::hacher($texteFinal);

        return $data;
    }
}
