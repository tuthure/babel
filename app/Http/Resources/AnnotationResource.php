<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Annotation
 */
final class AnnotationResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly ?Bibliotheque $locale = null,
        private readonly ?User $utilisateur = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = $this->locale ?? Bibliotheque::locale();
        $user = $this->utilisateur ?? $request->user('sanctum');
        $estBannie = $this->adresse->texte_banni_id !== null;

        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->canonique(),
            'contenu' => $this->contenu,
            'est_publique' => (bool) $this->est_publique,
            'masquee' => (bool) ($this->masque_le !== null || $estBannie),
            'a_convertir' => (bool) ($this->adresse->bibliotheque_id !== $locale->id),
            'auteur' => [
                'pseudo' => $this->utilisateur->pseudo,
            ],
            'est_a_moi' => $user !== null && $this->utilisateur_id === $user->id,
            'cree_le' => $this->created_at->toIso8601String(),
            'maj_le' => $this->updated_at->toIso8601String(),
        ];
    }
}
