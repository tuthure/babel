<?php

declare(strict_types=1);

use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('rechercher un texte valide via POST /app/recherches', function () {
    $response = $this->postJson('/api/v1/app/recherches', [
        'texte' => 'Bonjour Babel',
        'mode' => 'exact',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'bibliotheque',
            'adresse',
            'texte_normalise',
            'mode',
        ]);

    expect($response->json('bibliotheque'))->toBe(Bibliotheque::locale()->identifiant)
        ->and($response->json('mode'))->toBe('exact')
        ->and($response->json('texte_normalise'))->toBe('bonjour babel');
});

test('erreurs de validation sur POST /app/recherches', function () {
    $badMode = $this->postJson('/api/v1/app/recherches', [
        'texte' => 'bonjour',
        'mode' => 'inconnu',
    ]);
    $badMode->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_MODE');

    $emptyText = $this->postJson('/api/v1/app/recherches', [
        'texte' => '   ',
        'mode' => 'exact',
    ]);
    $emptyText->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_EMPTY_QUERY');

    $pageTooShort = $this->postJson('/api/v1/app/recherches', [
        'texte' => 'court',
        'mode' => 'page',
    ]);
    $pageTooShort->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PAGE_LENGTH');
});

test('la recherche par un membre enregistre l historique et permet de le lister et vider', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/app/recherches', [
        'texte' => 'Premier texte',
        'mode' => 'exact',
    ]);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/app/recherches', [
        'texte' => 'Deuxieme texte',
        'mode' => 'exact',
    ]);

    $listRes = $this->actingAs($user, 'sanctum')->getJson('/api/v1/app/moi/recherches');
    $listRes->assertStatus(200)
        ->assertJsonPath('total', 2);

    $rechercheId = $listRes->json('elements.0.id');

    // Suppression individuelle
    $delOne = $this->actingAs($user, 'sanctum')->deleteJson("/api/v1/app/moi/recherches/{$rechercheId}");
    $delOne->assertStatus(204);

    $listAfter = $this->actingAs($user, 'sanctum')->getJson('/api/v1/app/moi/recherches');
    $listAfter->assertStatus(200)
        ->assertJsonPath('total', 1);

    // Vidage complet
    $delAll = $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/app/moi/recherches');
    $delAll->assertStatus(204);

    $listEmpty = $this->actingAs($user, 'sanctum')->getJson('/api/v1/app/moi/recherches');
    $listEmpty->assertStatus(200)
        ->assertJsonPath('total', 0);
});

test('lancer une recherche reseau et consulter son etat', function () {
    $uuid = (string) Str::uuid();

    $lanceeRes = $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'Recherche dans le reseau',
        'mode' => 'exact',
    ]);

    $lanceeRes->assertStatus(202)
        ->assertJsonStructure([
            'identifiant',
            'texte_normalise',
            'mode',
            'locale' => ['bibliotheque', 'adresse'],
            'interroges',
            'absents',
            'delai_pair_ms',
            'canal',
        ]);

    expect($lanceeRes->json('identifiant'))->toBe($uuid);

    // Conflit si on relance avec le même identifiant
    $conflitRes = $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'Recherche doublon',
        'mode' => 'exact',
    ]);
    $conflitRes->assertStatus(409)
        ->assertJsonPath('erreurs.0.code', 'ERR_CONFLICT');

    // Consultation de l'état
    $etatRes = $this->getJson("/api/v1/app/recherches-reseau/{$uuid}");
    $etatRes->assertStatus(200)
        ->assertJsonPath('identifiant', $uuid)
        ->assertJsonStructure([
            'identifiant',
            'texte_normalise',
            'mode',
            'etat',
            'locale',
            'interroges',
            'absents',
            'resultats',
            'lancee_le',
        ]);
});

test('lister les bibliotheques du reseau', function () {
    Bibliotheque::create([
        'identifiant' => 'voisine',
        'nom' => 'Bibliothèque voisine',
        'url_actuelle' => 'http://voisine.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    $response = $this->getJson('/api/v1/app/bibliotheques');
    $response->assertStatus(200)
        ->assertJsonStructure([
            'elements' => [
                '*' => [
                    'identifiant',
                    'nom',
                    'description',
                    'est_locale',
                    'etat',
                    'dernier_contact_le',
                    'cle_changee_le',
                    'application_web',
                ],
            ],
        ]);

    // La bibliothèque locale doit être la première
    expect($response->json('elements.0.est_locale'))->toBeTrue();
});

test('lister les collections publiques locales via la route bibliotheque', function () {
    $local = Bibliotheque::locale();
    $user = User::factory()->create();

    Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection publique 1',
        'est_publique' => true,
    ]);

    $response = $this->getJson("/api/v1/app/bibliotheques/{$local->identifiant}/collections");
    $response->assertStatus(200)
        ->assertJsonStructure([
            'lot',
            'taille',
            'total',
            'elements' => [
                '*' => ['id', 'nom', 'description', 'nombre_pages', 'maj_le'],
            ],
        ])
        ->assertJsonPath('total', 1);
});

test('appels distants sur une bibliotheque du reseau', function () {
    $distant = Bibliotheque::create([
        'identifiant' => 'distante',
        'nom' => 'Bibliothèque distante',
        'url_actuelle' => 'http://distante.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    Http::fake([
        'http://distante.test/api/v1/collections?lot=1&taille=20' => Http::response([
            'lot' => 1,
            'taille' => 20,
            'total' => 1,
            'elements' => [
                [
                    'id' => '10',
                    'nom' => 'Collection distante',
                    'description' => '',
                    'nombre_pages' => 2,
                    'maj_le' => '2026-11-20T10:00:00+01:00',
                ],
            ],
        ], 200),
        'http://distante.test/api/v1/pages-populaires?taille=20' => Http::response([
            'elements' => [
                [
                    'bibliotheque' => 'distante',
                    'adresse' => '0-w1-s1-v1:1',
                    'score' => 42,
                ],
            ],
        ], 200),
    ]);

    $resCol = $this->getJson("/api/v1/app/bibliotheques/{$distant->identifiant}/collections");
    $resCol->assertStatus(200)
        ->assertJsonPath('elements.0.id', '10');

    $resPop = $this->getJson("/api/v1/app/bibliotheques/{$distant->identifiant}/pages-populaires");
    $resPop->assertStatus(200)
        ->assertJsonPath('elements.0.score', 42);
});
