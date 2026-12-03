<?php

namespace Database\Seeders;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Reglage;
use App\Models\Signalement;
use App\Models\TexteBanni;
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

        // 5. Initialiser des données de modération de démonstration (A4, A5, A6)
        $texteApplique = 'texte banni de demonstration';
        TexteBanni::firstOrCreate(
            ['empreinte' => TexteBanni::hacher($texteApplique)],
            [
                'texte' => $texteApplique,
                'motif' => 'Exemple de texte banni actif pour le réseau.',
                'origine_id' => $locale->id,
                'statut' => 'applique',
                'decide_le' => now(),
            ]
        );

        $textePropose = 'contenu signale a examiner';
        TexteBanni::firstOrCreate(
            ['empreinte' => TexteBanni::hacher($textePropose)],
            [
                'texte' => $textePropose,
                'motif' => 'Proposition de filtrage en attente de décision.',
                'origine_id' => $locale->id,
                'statut' => 'propose',
            ]
        );

        $premiereAdresse = Adresse::trouverOuCreer('0-w1-s1-v1:1', $locale);
        $annotationDemo = Annotation::firstOrCreate(
            [
                'utilisateur_id' => $membre->id,
                'adresse_id' => $premiereAdresse->id,
                'contenu' => 'Annotation publique de démonstration.',
            ],
            [
                'est_publique' => true,
            ]
        );

        Signalement::firstOrCreate(
            [
                'annotation_id' => $annotationDemo->id,
                'auteur_id' => $membre->id,
            ],
            [
                'motif' => 'Exemple de signalement en attente de modération.',
                'statut' => 'en_attente',
            ]
        );

        // 6. Initialiser les réglages par défaut (A8, A10)
        Reglage::firstOrCreate(['cle' => 'inscriptions_ouvertes'], ['valeur' => '1']);
        Reglage::firstOrCreate(['cle' => 'quota_api'], ['valeur' => '60']);
        Reglage::firstOrCreate(['cle' => 'duree_lien_visiteur_jours'], ['valeur' => '30']);
    }
}
