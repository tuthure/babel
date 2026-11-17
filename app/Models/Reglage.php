<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'cle',
    'valeur',
])]
class Reglage extends Model
{
    use HasFactory;

    protected $table = 'reglages';

    protected $primaryKey = 'cle';

    public $incrementing = false;

    protected $keyType = 'string';

    public static function lire(string $cle, ?string $defaut = null): ?string
    {
        $reglage = self::find($cle);

        return $reglage !== null ? $reglage->valeur : $defaut;
    }

    public static function ecrire(string $cle, ?string $valeur): void
    {
        self::updateOrCreate(
            ['cle' => $cle],
            ['valeur' => $valeur]
        );
    }
}
