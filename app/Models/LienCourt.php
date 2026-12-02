<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'slug',
    'utilisateur_id',
    'collection_id',
    'adresse_id',
    'passage',
    'visites',
    'expire_le',
    'masque_le',
])]
class LienCourt extends Model
{
    use HasFactory;

    protected $table = 'liens_courts';

    protected function casts(): array
    {
        return [
            'visites' => 'integer',
            'expire_le' => 'datetime',
            'masque_le' => 'datetime',
        ];
    }

    public static function genererSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(8));
        } while (self::where('slug', $slug)->exists());

        return $slug;
    }

    public function estExpire(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }

    public function estVisible(): bool
    {
        return $this->masque_le === null && ! $this->estExpire();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }

    /**
     * @return BelongsTo<Collection, $this>
     */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    /**
     * @return BelongsTo<Adresse, $this>
     */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class, 'adresse_id');
    }

    /**
     * @return HasMany<Signalement, $this>
     */
    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'lien_court_id');
    }
}
