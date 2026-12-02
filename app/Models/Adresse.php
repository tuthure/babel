<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'bibliotheque_id',
    'hexagone',
    'mur',
    'etagere',
    'volume',
    'page',
    'empreinte',
    'empreinte_livre',
    'texte_banni_id',
])]
class Adresse extends Model
{
    use HasFactory;

    protected $table = 'adresses';

    protected function casts(): array
    {
        return [
            'mur' => 'integer',
            'etagere' => 'integer',
            'volume' => 'integer',
            'page' => 'integer',
        ];
    }

    /**
     * Forme canonique de l'adresse : <hexagone>-w<mur>-s<étagère>-v<volume>:<page>
     */
    public function canonique(): string
    {
        $base = sprintf('%s-w%d-s%d-v%d', $this->hexagone, $this->mur, $this->etagere, $this->volume);

        return $this->page !== null ? "{$base}:{$this->page}" : $base;
    }

    /**
     * Adresse du livre (sans la page).
     */
    public function adresseLivre(): string
    {
        return sprintf('%s-w%d-s%d-v%d', $this->hexagone, $this->mur, $this->etagere, $this->volume);
    }

    public function estUnLivre(): bool
    {
        return $this->page === null;
    }

    public function estBannie(): bool
    {
        return $this->texte_banni_id !== null;
    }

    /**
     * Trouve ou enregistre une adresse pour une bibliothèque donnée.
     *
     * @param  string  $adresseStr  L'adresse sous sa forme canonique
     * @param  Bibliotheque|null  $bibliotheque  La bibliothèque cible (locale par défaut)
     */
    public static function trouverOuCreer(string $adresseStr, ?Bibliotheque $bibliotheque = null): self
    {
        $biblio = $bibliotheque ?? Bibliotheque::locale();

        if (preg_match('/\A([^-]+)-w([0-9]+)-s([0-9]+)-v([0-9]+)(?::([0-9]+))?\z/', $adresseStr, $m) !== 1) {
            throw new \InvalidArgumentException("Format d'adresse invalide : {$adresseStr}");
        }

        $hexagone = $m[1];
        $mur = (int) $m[2];
        $etagere = (int) $m[3];
        $volume = (int) $m[4];
        $page = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : null;

        $baseLivre = sprintf('%s-w%d-s%d-v%d', $hexagone, $mur, $etagere, $volume);
        $canonique = $page !== null ? "{$baseLivre}:{$page}" : $baseLivre;

        $empreinte = hash('sha256', $canonique);
        $empreinteLivre = hash('sha256', $baseLivre);

        /** @var self $adresse */
        $adresse = self::firstOrCreate(
            [
                'bibliotheque_id' => $biblio->id,
                'empreinte' => $empreinte,
            ],
            [
                'hexagone' => $hexagone,
                'mur' => $mur,
                'etagere' => $etagere,
                'volume' => $volume,
                'page' => $page,
                'empreinte_livre' => $empreinteLivre,
            ]
        );

        return $adresse;
    }

    /**
     * @return BelongsTo<Bibliotheque, $this>
     */
    public function bibliotheque(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class, 'bibliotheque_id');
    }

    /**
     * @return BelongsTo<TexteBanni, $this>
     */
    public function texteBanni(): BelongsTo
    {
        return $this->belongsTo(TexteBanni::class, 'texte_banni_id');
    }

    /**
     * @return HasMany<MarquePage, $this>
     */
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class, 'adresse_id');
    }

    /**
     * @return HasMany<CollectionPage, $this>
     */
    public function collectionPages(): HasMany
    {
        return $this->hasMany(CollectionPage::class, 'adresse_id');
    }

    /**
     * @return HasMany<Annotation, $this>
     */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class, 'adresse_id');
    }

    /**
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'adresse_id');
    }

    /**
     * @return HasMany<LienCourt, $this>
     */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class, 'adresse_id');
    }
}
