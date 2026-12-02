<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['pseudo', 'email', 'password', 'role', 'suspendu_le', 'derniere_connexion_le'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function getFilamentName(): string
    {
        return $this->pseudo ?? $this->email;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->estAdmin() && ! $this->estSuspendu();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspendu_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function estAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function estSuspendu(): bool
    {
        return $this->suspendu_le !== null;
    }

    /**
     * @return HasMany<MarquePage, $this>
     */
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Collection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Annotation, $this>
     */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<LienCourt, $this>
     */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Recherche, $this>
     */
    public function recherches(): HasMany
    {
        return $this->hasMany(Recherche::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Signalement, $this>
     */
    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'auteur_id');
    }
}
