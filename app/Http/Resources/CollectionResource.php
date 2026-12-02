<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Collection
 */
final class CollectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = Bibliotheque::locale();

        $pages = $this->pages()
            ->with('adresse.bibliotheque')
            ->orderBy('position')
            ->get()
            ->map(fn (CollectionPage $cp): array => [
                'position' => (int) $cp->position,
                'bibliotheque' => $cp->adresse->bibliotheque->identifiant,
                'adresse' => $cp->adresse->canonique(),
                'masquee' => (bool) ($cp->adresse->texte_banni_id !== null),
                'a_convertir' => (bool) ($cp->adresse->bibliotheque_id !== $locale->id),
            ])->values()->all();

        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'est_publique' => (bool) $this->est_publique,
            'masquee' => (bool) ($this->masque_le !== null),
            'nombre_pages' => count($pages),
            'cree_le' => $this->created_at->toIso8601String(),
            'maj_le' => $this->updated_at->toIso8601String(),
            'pages' => $pages,
        ];
    }
}
