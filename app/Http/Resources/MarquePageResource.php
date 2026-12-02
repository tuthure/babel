<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Bibliotheque;
use App\Models\MarquePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MarquePage
 */
final class MarquePageResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly ?Bibliotheque $locale = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = $this->locale ?? Bibliotheque::locale();

        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->canonique(),
            'titre' => $this->titre,
            'a_convertir' => (bool) ($this->adresse->bibliotheque_id !== $locale->id),
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
