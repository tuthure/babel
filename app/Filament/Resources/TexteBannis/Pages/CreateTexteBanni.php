<?php

declare(strict_types=1);

namespace App\Filament\Resources\TexteBannis\Pages;

use App\Filament\Resources\TexteBannis\TexteBanniResource;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Services\NormaliseurTexte;
use Filament\Resources\Pages\CreateRecord;

class CreateTexteBanni extends CreateRecord
{
    protected static string $resource = TexteBanniResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $texteNormalise = NormaliseurTexte::normaliser((string) ($data['texte'] ?? ''), 'exact');
        $texteFinal = $texteNormalise !== '' ? $texteNormalise : (string) ($data['texte'] ?? '');

        $data['texte'] = $texteFinal;
        $data['empreinte'] = TexteBanni::hacher($texteFinal);
        $data['origine_id'] ??= Bibliotheque::locale()->id;

        if (($data['statut'] ?? 'propose') === 'applique' && empty($data['decide_le'])) {
            $data['decide_le'] = now();
        }

        return $data;
    }
}
