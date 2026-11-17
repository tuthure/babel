<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'jour',
    'pages_lues',
    'recherches',
])]
class ActiviteJour extends Model
{
    use HasFactory;

    protected $table = 'activite_jours';

    protected $primaryKey = 'jour';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'jour' => 'date:Y-m-d',
            'pages_lues' => 'integer',
            'recherches' => 'integer',
        ];
    }

    public static function enregistrerLecture(int $nombre = 1): void
    {
        $jour = now()->toDateString();
        /** @var self|null $record */
        $record = self::where('jour', $jour)->first();
        if ($record === null) {
            self::create([
                'jour' => $jour,
                'pages_lues' => $nombre,
                'recherches' => 0,
            ]);
        } else {
            $record->increment('pages_lues', $nombre);
        }
    }

    public static function enregistrerRecherche(): void
    {
        $jour = now()->toDateString();
        /** @var self|null $record */
        $record = self::where('jour', $jour)->first();
        if ($record === null) {
            self::create([
                'jour' => $jour,
                'pages_lues' => 0,
                'recherches' => 1,
            ]);
        } else {
            $record->increment('recherches');
        }
    }
}
