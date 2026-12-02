<?php

declare(strict_types=1);

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('un membre peut exporter toutes ses donnees au format commun', function () {
    $user = User::factory()->create(['pseudo' => 'alexandre', 'email' => 'alex@example.com']);
    $biblio = Bibliotheque::locale();

    // Créer des données pour l'utilisateur
    $adr = Adresse::trouverOuCreer('0-w1-s1-v1:1', $biblio);
    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'titre' => 'Mon repère']);
    $col = Collection::create(['utilisateur_id' => $user->id, 'nom' => 'Mes pépites', 'est_publique' => true]);
    CollectionPage::create(['collection_id' => $col->id, 'adresse_id' => $adr->id, 'position' => 1]);
    Annotation::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'contenu' => 'Note importante', 'publique' => true]);
    Vote::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'valeur' => 1]);
    Recherche::create(['utilisateur_id' => $user->id, 'texte' => 'univers infini', 'mode' => 'exact', 'portee' => 'locale']);
    LienCourt::create(['slug' => 'exp001', 'utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'visites' => 0]);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/app/moi/export');

    $response->assertStatus(200)
        ->assertHeader('Content-Disposition')
        ->assertJsonStructure([
            'format',
            'exporte_le',
            'bibliotheque',
            'profil' => ['pseudo', 'email', 'cree_le'],
            'marque_pages' => [['bibliotheque', 'adresse', 'titre', 'cree_le']],
            'collections' => [['nom', 'description', 'est_publique', 'pages' => [['position', 'bibliotheque', 'adresse']], 'cree_le']],
            'annotations' => [['bibliotheque', 'adresse', 'contenu', 'est_publique', 'cree_le', 'maj_le']],
            'votes' => [['bibliotheque', 'adresse', 'valeur', 'cree_le']],
            'recherches' => [['texte', 'mode', 'portee', 'cree_le']],
            'liens_courts' => [['slug', 'cible', 'passage', 'visites', 'expire_le', 'cree_le']],
        ]);

    expect($response->json('format'))->toBe('babel-export/v1')
        ->and($response->json('profil.pseudo'))->toBe('alexandre')
        ->and($response->json('marque_pages'))->toHaveCount(1)
        ->and($response->json('collections'))->toHaveCount(1)
        ->and($response->json('annotations'))->toHaveCount(1)
        ->and($response->json('votes'))->toHaveCount(1)
        ->and($response->json('recherches'))->toHaveCount(1)
        ->and($response->json('liens_courts'))->toHaveCount(1);
});

test('importer un fichier invalide renvoie 422 avec les erreurs specifiques', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/app/moi/import', [
        'format' => 'invalide',
        'marque_pages' => [
            ['adresse' => 'adresse-completement-fausse'],
        ],
    ]);

    $response->assertStatus(422)
        ->assertJsonStructure(['erreurs' => [['code', 'champ', 'message']]]);

    $codes = collect($response->json('erreurs'))->pluck('code')->all();
    expect($codes)->each->toBe('ERR_INVALID_IMPORT');
});

test('importer un fichier valide cree les marque-pages collections et annotations privees', function () {
    $user = User::factory()->create();

    $exportData = [
        'format' => 'babel-export/v1',
        'exporte_le' => now()->toIso8601String(),
        'bibliotheque' => 'voisine',
        'profil' => [
            'pseudo' => 'ancien_pseudo',
            'email' => 'ancien@test.com',
            'cree_le' => now()->toIso8601String(),
        ],
        'marque_pages' => [
            [
                'bibliotheque' => 'voisine',
                'adresse' => '0-w1-s1-v1:1',
                'titre' => 'Marque-page importé',
                'cree_le' => now()->toIso8601String(),
            ],
        ],
        'collections' => [
            [
                'nom' => 'Collection importée',
                'description' => 'Ma description',
                'est_publique' => true, // doit arriver privée !
                'pages' => [
                    [
                        'position' => 1,
                        'bibliotheque' => 'voisine',
                        'adresse' => '0-w1-s1-v1:2',
                    ],
                ],
                'cree_le' => now()->toIso8601String(),
            ],
        ],
        'annotations' => [
            [
                'bibliotheque' => 'voisine',
                'adresse' => '0-w1-s1-v1:3',
                'contenu' => 'Annotation importée',
                'est_publique' => true, // doit arriver privée !
                'cree_le' => now()->toIso8601String(),
                'maj_le' => now()->toIso8601String(),
            ],
        ],
        'votes' => [],
        'recherches' => [],
        'liens_courts' => [],
    ];

    $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/app/moi/import', $exportData);

    $response->assertStatus(202)
        ->assertJson([
            'importes' => [
                'marque_pages' => 1,
                'collections' => 1,
                'annotations' => 1,
            ],
            'fusionnes' => 0,
        ]);

    expect($user->marquePages()->count())->toBe(1)
        ->and($user->collections()->count())->toBe(1)
        ->and($user->annotations()->count())->toBe(1);

    // Les collections et annotations importées doivent être strictement privées
    $col = $user->collections()->first();
    expect($col->est_publique)->toBeFalse();

    $ann = $user->annotations()->first();
    expect($ann->est_publique)->toBeFalse();

    // Consultation de l'état d'avancement de la conversion
    $etatRes = $this->actingAs($user, 'sanctum')->getJson('/api/v1/app/moi/import');
    $etatRes->assertStatus(200)
        ->assertJsonStructure(['a_convertir', 'derniere_tentative_le']);

    expect($etatRes->json('a_convertir'))->toBeGreaterThan(0);
});
