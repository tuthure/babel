<?php

declare(strict_types=1);

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\TexteBanni;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('GET /api/v1/collections liste les collections publiques et non masquées (B3)', function () {
    $user = User::factory()->create();

    // Collection publique visible
    $col1 = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Première collection',
        'description' => 'Description publique',
        'est_publique' => true,
    ]);

    // Collection privée (ne doit pas apparaître)
    Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection secrète',
        'est_publique' => false,
    ]);

    // Collection masquée (ne doit pas apparaître)
    Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection modérée',
        'est_publique' => true,
        'masque_le' => now(),
    ]);

    $response = $this->getJson('/api/v1/collections');

    $response->assertOk()
        ->assertJsonStructure([
            'lot',
            'taille',
            'total',
            'elements' => [
                ['id', 'nom', 'description', 'nombre_pages', 'maj_le'],
            ],
        ])
        ->assertJson([
            'total' => 1,
            'lot' => 1,
            'elements' => [
                [
                    'id' => (string) $col1->id,
                    'nom' => 'Première collection',
                ],
            ],
        ]);
});

test('GET /api/v1/collections valide les paramètres lot et taille (422)', function () {
    $this->getJson('/api/v1/collections?lot=0')
        ->assertStatus(422)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_INVALID_PARAMETER', 'champ' => 'lot'],
            ],
        ]);

    $this->getJson('/api/v1/collections?taille=100')
        ->assertStatus(422)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_INVALID_PARAMETER', 'champ' => 'taille'],
            ],
        ]);
});

test('GET /api/v1/collections/{id} affiche une collection publique et filtre les pages bannies (B3)', function () {
    $user = User::factory()->create();
    $biblio = Bibliotheque::locale();

    $banni = TexteBanni::create([
        'texte' => 'texte banni',
        'empreinte' => TexteBanni::hacher('texte banni'),
        'origine_id' => $biblio->id,
        'statut' => 'applique',
    ]);

    $adresse1 = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $adresse2 = Adresse::trouverOuCreer('0-w1-s1-v1:2');
    $adresse2->update(['texte_banni_id' => $banni->id]); // Page bannie

    $collection = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection avec filtre',
        'est_publique' => true,
    ]);

    CollectionPage::create(['collection_id' => $collection->id, 'position' => 1, 'adresse_id' => $adresse1->id]);
    CollectionPage::create(['collection_id' => $collection->id, 'position' => 2, 'adresse_id' => $adresse2->id]);

    $response = $this->getJson("/api/v1/collections/{$collection->id}");

    $response->assertOk()
        ->assertJson([
            'id' => (string) $collection->id,
            'nombre_pages' => 1, // La page 2 est bannie et donc retirée
            'pages' => [
                [
                    'position' => 1,
                    'bibliotheque' => $biblio->identifiant,
                    'adresse' => '0-w1-s1-v1:1',
                ],
            ],
        ]);
});

test('GET /api/v1/collections/{id} renvoie 404 pour une collection privée ou introuvable', function () {
    $user = User::factory()->create();
    $colPrivee = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Privée',
        'est_publique' => false,
    ]);

    $this->getJson("/api/v1/collections/{$colPrivee->id}")
        ->assertStatus(404)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_NOT_FOUND', 'champ' => 'id'],
            ],
        ]);

    $this->getJson('/api/v1/collections/99999')
        ->assertStatus(404);
});

test('GET /api/v1/pages-populaires renvoie les pages triées par score sans les pages bannies (B4)', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    $biblio = Bibliotheque::locale();

    $adresse1 = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $adresse2 = Adresse::trouverOuCreer('0-w1-s1-v1:2');
    $adresseBannie = Adresse::trouverOuCreer('0-w1-s1-v1:3');

    $banni = TexteBanni::create([
        'texte' => 'interdit',
        'empreinte' => TexteBanni::hacher('interdit'),
        'origine_id' => $biblio->id,
        'statut' => 'applique',
    ]);
    $adresseBannie->update(['texte_banni_id' => $banni->id]);

    // Adresse 1 : 2 votes (+1) + 1 marque-page = score 3
    Vote::create(['utilisateur_id' => $user1->id, 'adresse_id' => $adresse1->id, 'valeur' => 1]);
    Vote::create(['utilisateur_id' => $user2->id, 'adresse_id' => $adresse1->id, 'valeur' => 1]);
    MarquePage::create(['utilisateur_id' => $user1->id, 'adresse_id' => $adresse1->id]);

    // Adresse 2 : 1 marque-page = score 1
    MarquePage::create(['utilisateur_id' => $user2->id, 'adresse_id' => $adresse2->id]);

    // Adresse bannie : même avec score élevé, ne doit pas apparaître
    Vote::create(['utilisateur_id' => $user1->id, 'adresse_id' => $adresseBannie->id, 'valeur' => 1]);

    $response = $this->getJson('/api/v1/pages-populaires?taille=10');

    $response->assertOk()
        ->assertJson([
            'elements' => [
                [
                    'bibliotheque' => $biblio->identifiant,
                    'adresse' => '0-w1-s1-v1:1',
                    'score' => 3,
                ],
                [
                    'bibliotheque' => $biblio->identifiant,
                    'adresse' => '0-w1-s1-v1:2',
                    'score' => 1,
                ],
            ],
        ]);

    $elements = $response->json('elements');
    expect(count($elements))->toBe(2);
});

test('GET /api/v1/textes-bannis exige le jeton réseau et renvoie les textes appliqués (B5, A6)', function () {
    $biblioLocale = Bibliotheque::locale();
    $networkToken = 'mon_jeton_secret_de_test';
    config(['babel.network_token' => $networkToken]);

    // Texte local appliqué (doit apparaître)
    $tb1 = TexteBanni::create([
        'texte' => 'texte banni local',
        'empreinte' => TexteBanni::hacher('texte banni local'),
        'motif' => 'Texte haineux',
        'origine_id' => $biblioLocale->id,
        'statut' => 'applique',
        'decide_le' => now(),
    ]);

    // Texte rejeté (ne doit pas apparaître)
    TexteBanni::create([
        'texte' => 'texte rejete',
        'empreinte' => TexteBanni::hacher('texte rejete'),
        'origine_id' => $biblioLocale->id,
        'statut' => 'rejete',
    ]);

    // Texte banni provenant d'un pair (ne doit jamais être republié, même appliqué)
    $pair = Bibliotheque::create([
        'identifiant' => 'pair-origine',
        'nom' => 'Pair Origine',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    TexteBanni::create([
        'texte' => 'texte banni pair',
        'empreinte' => TexteBanni::hacher('texte banni pair'),
        'origine_id' => $pair->id,
        'statut' => 'applique',
        'decide_le' => now(),
    ]);

    // 1. Appel sans jeton : 401
    $this->getJson('/api/v1/textes-bannis')
        ->assertStatus(401)
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_INVALID_NETWORK_TOKEN'],
            ],
        ]);

    // 2. Appel avec mauvais jeton : 401
    $this->withHeaders(['Authorization' => 'Bearer mauvais_jeton'])
        ->getJson('/api/v1/textes-bannis')
        ->assertStatus(401);

    // 3. Appel avec le bon jeton : 200 avec Cache-Control: no-store
    $response = $this->withHeaders(['Authorization' => "Bearer {$networkToken}"])
        ->getJson('/api/v1/textes-bannis');

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store')
        ->assertJsonCount(1, 'elements')
        ->assertJson([
            'elements' => [
                [
                    'texte' => 'texte banni local',
                    'motif' => 'Texte haineux',
                ],
            ],
        ]);
});

test('babel:relever-bannis importe les textes des pairs en statut propose sans les republier (A7)', function () {
    Bibliotheque::locale();
    $networkToken = 'jeton_reseau_test';
    config(['babel.network_token' => $networkToken]);

    $pair = Bibliotheque::create([
        'identifiant' => 'pair-mod',
        'nom' => 'Pair Modération',
        'url_actuelle' => 'https://pair-mod.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://pair-mod.test/api/v1/textes-bannis' => Http::response([
            'elements' => [
                [
                    'texte' => 'mot banni du pair',
                    'empreinte' => TexteBanni::hacher('mot banni du pair'),
                    'motif' => 'Motif du pair',
                    'banni_le' => now()->toIso8601String(),
                ],
            ],
        ], 200),
    ]);

    $this->artisan('babel:relever-bannis')->assertSuccessful();

    $importe = TexteBanni::where('texte', 'mot banni du pair')->first();
    expect($importe)->not->toBeNull()
        ->and($importe->origine_id)->toBe($pair->id)
        ->and($importe->statut)->toBe('propose')
        ->and($importe->motif)->toBe('Motif du pair');

    // Même si appliqué localement, un texte originaire d'un pair n'est pas republié sur GET /textes-bannis
    $importe->update(['statut' => 'applique', 'decide_le' => now()]);

    $this->withHeaders(['Authorization' => "Bearer {$networkToken}"])
        ->getJson('/api/v1/textes-bannis')
        ->assertOk()
        ->assertJsonCount(0, 'elements');
});
