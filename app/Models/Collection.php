<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'utilisateur_id',
    'nom',
    'description',
    'est_publique',
    'masque_le',
])]
class Collection extends Model
{
    use HasFactory;

    protected $table = 'collections';

    protected function casts(): array
    {
        return [
            'est_publique' => 'boolean',
            'masque_le' => 'datetime',
        ];
    }

    public function estVisiblePubliquement(): bool
    {
        return $this->est_publique && $this->masque_le === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<CollectionPage, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(CollectionPage::class, 'collection_id')->orderBy('position');
    }

    /**
     * @return HasMany<LienCourt, $this>
     */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class, 'collection_id');
    }

    /**
     * @return HasMany<Signalement, $this>
     */
    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'collection_id');
    }
}
