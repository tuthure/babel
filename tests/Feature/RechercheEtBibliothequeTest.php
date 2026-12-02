<?php

declare(strict_types=1);

use App\Events\RechercheReseauResultat;
use App\Events\RechercheReseauTerminee;
use App\Jobs\InterrogerPairRecherche;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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
        ->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS');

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

test('la recherche reseau dispatche un job par pair en ligne et ignore les pairs hors ligne', function () {
    Queue::fake();

    $enLigne = Bibliotheque::create([
        'identifiant' => 'pair-actif',
        'nom' => 'Pair Actif',
        'url_actuelle' => 'https://pair-actif.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    Bibliotheque::create([
        'identifiant' => 'pair-eteint',
        'nom' => 'Pair Éteint',
        'url_actuelle' => 'https://pair-eteint.test',
        'est_locale' => false,
        'etat' => 'hors_ligne',
    ]);

    $uuid = (string) Str::uuid();

    $response = $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'Bonjour Babel',
        'mode' => 'exact',
    ]);

    $response->assertStatus(202)
        ->assertJsonPath('interroges', ['pair-actif'])
        ->assertJsonPath('absents', ['pair-eteint']);

    Queue::assertPushed(InterrogerPairRecherche::class, 1);
    Queue::assertPushed(
        InterrogerPairRecherche::class,
        fn (InterrogerPairRecherche $job): bool => $job->identifiantRecherche === $uuid
            && $job->bibliothequeId === $enLigne->id
            && $job->texteNormalise === 'bonjour babel'
            && $job->mode === 'exact'
    );
});

test('la recherche reseau interroge les pairs, gere trouve, 429 et hors_ligne, et diffuse les evenements', function () {
    Event::fake([RechercheReseauResultat::class, RechercheReseauTerminee::class]);
    Http::preventStrayRequests();

    $pairOk = Bibliotheque::create([
        'identifiant' => 'pair-ok',
        'nom' => 'Pair OK',
        'url_actuelle' => 'https://pair-ok.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 2,
    ]);

    $pairOccupe = Bibliotheque::create([
        'identifiant' => 'pair-occupe',
        'nom' => 'Pair Occupé',
        'url_actuelle' => 'https://pair-occupe.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 0,
    ]);

    $pairKo = Bibliotheque::create([
        'identifiant' => 'pair-ko',
        'nom' => 'Pair KO',
        'url_actuelle' => 'https://pair-ko.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 2,
    ]);

    Http::fake([
        'https://pair-ok.test/api/v1/recherches' => Http::response([
            'bibliotheque' => 'pair-ok',
            'texte_normalise' => 'bonjour babel',
            'mode' => 'exact',
            'adresse' => 'abc-w1-s1-v1:1',
        ], 200),
        'https://pair-occupe.test/api/v1/recherches' => Http::response([], 429),
        'https://pair-ko.test/api/v1/recherches' => Http::failedConnection(),
    ]);

    $uuid = (string) Str::uuid();

    $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'Bonjour Babel',
        'mode' => 'exact',
    ])->assertStatus(202);

    $etatRes = $this->getJson("/api/v1/app/recherches-reseau/{$uuid}");
    $etatRes->assertStatus(200)
        ->assertJsonPath('etat', 'terminee');

    $resultats = collect($etatRes->json('resultats'))->keyBy('bibliotheque');

    expect($resultats['pair-ok']['statut'])->toBe('trouve')
        ->and($resultats['pair-ok']['adresse'])->toBe('abc-w1-s1-v1:1')
        ->and($resultats['pair-occupe']['statut'])->toBe('occupe')
        ->and($resultats['pair-ko']['statut'])->toBe('sans_reponse');

    expect($pairOk->fresh()->echecs_consecutifs)->toBe(0)
        ->and($pairOccupe->fresh()->echecs_consecutifs)->toBe(0)
        ->and($pairKo->fresh()->echecs_consecutifs)->toBe(3)
        ->and($pairKo->fresh()->etat)->toBe('hors_ligne');

    Event::assertDispatched(RechercheReseauResultat::class, 3);
    Event::assertDispatched(
        RechercheReseauTerminee::class,
        fn (RechercheReseauTerminee $event): bool => $event->identifiant === $uuid
            && $event->interroges === 3
            && $event->ontRepondu === 1
            && $event->absents === ['pair-occupe', 'pair-ko']
    );
});
