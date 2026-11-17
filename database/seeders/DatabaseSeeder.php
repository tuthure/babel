<?php

namespace Database\Seeders;

use App\Models\Bibliotheque;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Initialiser la bibliothèque locale (Règle 5)
        Bibliotheque::locale();

        // 2. Créer l'administrateur initial (A3, A8)
        User::firstOrCreate(
            ['email' => 'admin@babel.test'],
            [
                'pseudo' => 'admin',
                'password' => Hash::make('password'),
                'role' => 'admin',
            ]
        );

        // 3. Créer un membre de démonstration (M1)
        User::firstOrCreate(
            ['email' => 'membre@babel.test'],
            [
                'pseudo' => 'lecteur',
                'password' => Hash::make('password'),
                'role' => 'membre',
            ]
        );

        // 4. Initialiser les réglages par défaut (A8, A10)
        Reglage::firstOrCreate(['cle' => 'inscriptions_ouvertes'], ['valeur' => '1']);
        Reglage::firstOrCreate(['cle' => 'quota_api'], ['valeur' => '60']);
        Reglage::firstOrCreate(['cle' => 'duree_lien_visiteur_jours'], ['valeur' => '30']);
    }
}
