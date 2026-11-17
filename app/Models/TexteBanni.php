<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'texte',
    'empreinte',
    'motif',
    'origine_id',
    'statut',
    'decide_le',
])]
class TexteBanni extends Model
{
    use HasFactory;

    protected $table = 'textes_bannis';

    protected function casts(): array
    {
        return [
            'decide_le' => 'datetime',
        ];
    }

    public static function hacher(string $texte): string
    {
        return hash('sha256', $texte);
    }

    public function estApplique(): bool
    {
        return $this->statut === 'applique';
    }

    /**
     * @return BelongsTo<Bibliotheque, $this>
     */
    public function origine(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class, 'origine_id');
    }

    /**
     * @return HasMany<Adresse, $this>
     */
    public function adressesMarquees(): HasMany
    {
        return $this->hasMany(Adresse::class, 'texte_banni_id');
    }
}
