<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'identifiant',
    'nom',
    'description',
    'url_actuelle',
    'application_web',
    'est_locale',
    'etat',
    'echecs_consecutifs',
    'dernier_contact_le',
    'vue_annuaire_le',
    'empreinte_cle',
    'cle_changee_le',
])]
class Bibliotheque extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'est_locale' => 'boolean',
            'echecs_consecutifs' => 'integer',
            'dernier_contact_le' => 'datetime',
            'vue_annuaire_le' => 'datetime',
            'cle_changee_le' => 'datetime',
        ];
    }

    /**
     * Règle 5 : Récupère ou initialise la bibliothèque locale unique.
     */
    public static function locale(): self
    {
        $identifiant = (string) config('babel.identifiant', 'locale');

        /** @var self $locale */
        $locale = self::firstOrCreate(
            ['est_locale' => true],
            [
                'identifiant' => $identifiant,
                'nom' => config('babel.nom', 'Ma Bibliothèque de Babel'),
                'description' => config('babel.description', ''),
                'url_actuelle' => config('app.url', 'http://localhost:8000'),
                'application_web' => config('babel.application_web', 'http://localhost:4200'),
                'etat' => 'en_ligne',
            ]
        );

        if ($locale->identifiant !== $identifiant) {
            $locale->update(['identifiant' => $identifiant]);
        }

        return $locale;
    }

    /**
     * @return HasMany<Adresse, $this>
     */
    public function adresses(): HasMany
    {
        return $this->hasMany(Adresse::class, 'bibliotheque_id');
    }

    /**
     * @return HasMany<TexteBanni, $this>
     */
    public function textesBannis(): HasMany
    {
        return $this->hasMany(TexteBanni::class, 'origine_id');
    }
}
