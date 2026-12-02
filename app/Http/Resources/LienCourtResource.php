<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LienCourt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LienCourt
 */
final class LienCourtResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->collection_id !== null) {
            $cible = [
                'type' => 'collection',
                'id' => (string) $this->collection_id,
            ];
        } else {
            $cible = [
                'type' => 'adresse',
                'bibliotheque' => $this->adresse->bibliotheque->identifiant,
                'adresse' => $this->adresse->canonique(),
                'niveau' => $this->adresse->estUnLivre() ? 'livre' : 'page',
            ];
        }

        return [
            'slug' => $this->slug,
            'cible' => $cible,
            'passage' => $this->passage,
            'visites' => (int) $this->visites,
            'expire_le' => $this->expire_le?->toIso8601String(),
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
