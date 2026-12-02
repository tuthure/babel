<?php

namespace Database\Seeders;

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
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
        $locale = Bibliotheque::locale();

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
        $membre = User::firstOrCreate(
            ['email' => 'membre@babel.test'],
            [
                'pseudo' => 'lecteur',
                'password' => Hash::make('password'),
                'role' => 'membre',
            ]
        );

        // 4. Créer une collection publique de démonstration avec des pages (B3)
        $collection = Collection::firstOrCreate(
            [
                'utilisateur_id' => $membre->id,
                'nom' => 'Premières découvertes',
            ],
            [
                'description' => 'Sélection publique de pages remarquables de la bibliothèque.',
                'est_publique' => true,
            ]
        );

        $adressesDemo = [
            1 => '0-w1-s1-v1:1',
            2 => '0-w1-s1-v1:2',
        ];

        foreach ($adressesDemo as $position => $adresseCanonique) {
            $adresse = Adresse::trouverOuCreer($adresseCanonique, $locale);
            CollectionPage::firstOrCreate(
                [
                    'collection_id' => $collection->id,
                    'position' => $position,
                ],
                [
                    'adresse_id' => $adresse->id,
                ]
            );
        }

        // 5. Initialiser les réglages par défaut (A8, A10)
        Reglage::firstOrCreate(['cle' => 'inscriptions_ouvertes'], ['valeur' => '1']);
        Reglage::firstOrCreate(['cle' => 'quota_api'], ['valeur' => '60']);
        Reglage::firstOrCreate(['cle' => 'duree_lien_visiteur_jours'], ['valeur' => '30']);
    }
}
