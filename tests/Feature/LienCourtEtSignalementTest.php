<?php

declare(strict_types=1);

use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('un visiteur peut creer un lien court vers une page sans passage', function () {
    $response = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1:1',
        ],
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'slug',
            'cible' => ['type', 'bibliotheque', 'adresse', 'niveau'],
            'passage',
            'visites',
            'expire_le',
            'cree_le',
        ]);

    expect($response->json('cible.type'))->toBe('adresse')
        ->and($response->json('cible.adresse'))->toBe('0-w1-s1-v1:1')
        ->and($response->json('cible.niveau'))->toBe('page')
        ->and($response->json('passage'))->toBeNull()
        ->and($response->json('expire_le'))->not->toBeNull();
});

test('un visiteur peut creer un lien court avec un passage valide', function () {
    /** @var Moteur $moteur */
    $moteur = app(Moteur::class);
    $pageTexte = $moteur->lire('0-w1-s1-v1:1');
    $passage = mb_substr($pageTexte, 10, 20);

    $response = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1:1',
        ],
        'passage' => $passage,
    ]);

    $response->assertStatus(201)
        ->assertJson([
            'passage' => $passage,
        ]);
});

test('un lien court refuse un passage qui ne figure pas dans la page', function () {
    $response = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1:1',
        ],
        'passage' => 'ce passage est impossible de figurer exactement avec du 12345!',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')
        ->assertJsonPath('erreurs.0.champ', 'passage');
});

test('un lien court refuse un passage sur un livre', function () {
    $response = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1',
        ],
        'passage' => 'texte',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')
        ->assertJsonPath('erreurs.0.champ', 'passage');
});

test('un membre peut creer un lien permanent', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1:1',
        ],
        'expire_le' => null,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('expire_le', null);
});

test('un visiteur ou un membre peut creer un lien court vers une collection publique', function () {
    $user = User::factory()->create();
    $col = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Ma super collection',
        'est_publique' => true,
    ]);

    $response = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'collection',
            'id' => (string) $col->id,
        ],
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('cible.type', 'collection')
        ->assertJsonPath('cible.id', (string) $col->id);

    $slug = $response->json('slug');

    // Ouvrir le lien court vers une collection
    $openRes = $this->getJson("/api/v1/app/liens-courts/{$slug}");
    $openRes->assertStatus(200)
        ->assertJsonPath('cible.type', 'collection')
        ->assertJsonPath('cible.collection.nom', 'Ma super collection');
});

test('un lien court vers une collection privee est interdit aux tiers', function () {
    $user = User::factory()->create();
    $col = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection secrete',
        'est_publique' => false,
    ]);

    // Visiteur ne peut pas créer de lien vers cette collection
    $resVisiteur = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'collection',
            'id' => (string) $col->id,
        ],
    ]);
    $resVisiteur->assertStatus(404);

    // Propriétaire peut créer un lien vers sa collection privée
    $resOwner = $this->actingAs($user, 'sanctum')->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'collection',
            'id' => (string) $col->id,
        ],
    ]);
    $resOwner->assertStatus(201);
    $slug = $resOwner->json('slug');

    // Visiteur ne peut pas l'ouvrir (collection privée)
    app('auth')->forgetGuards();
    $openVisitor = $this->getJson("/api/v1/app/liens-courts/{$slug}");
    $openVisitor->assertStatus(404);

    // Propriétaire peut l'ouvrir
    $openOwner = $this->actingAs($user, 'sanctum')->getJson("/api/v1/app/liens-courts/{$slug}");
    $openOwner->assertStatus(200);
});

test('ouvrir un lien court incremente son compteur de visites', function () {
    $createRes = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1:1',
        ],
    ]);

    $slug = $createRes->json('slug');

    $openRes = $this->getJson("/api/v1/app/liens-courts/{$slug}");
    $openRes->assertStatus(200)
        ->assertJsonStructure([
            'slug',
            'cible' => ['type', 'bibliotheque', 'adresse', 'niveau', 'adresse_a_ouvrir'],
            'passage',
            'expire_le',
        ]);

    $lien = LienCourt::where('slug', $slug)->first();
    expect($lien->visites)->toBe(1);
});

test('ouvrir un lien court expire repond 410', function () {
    $user = User::factory()->create();
    $lien = LienCourt::create([
        'slug' => 'expir001',
        'utilisateur_id' => $user->id,
        'expire_le' => now()->subDay(),
        'visites' => 0,
    ]);

    $response = $this->getJson("/api/v1/app/liens-courts/{$lien->slug}");
    $response->assertStatus(410)
        ->assertJsonPath('erreurs.0.code', 'ERR_SHORT_LINK_EXPIRED')
        ->assertJsonPath('erreurs.0.champ', 'slug');
});

test('un membre peut lister et supprimer ses liens courts', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $this->actingAs($user1, 'sanctum')->postJson('/api/v1/app/liens-courts', [
        'cible' => [
            'type' => 'adresse',
            'adresse' => '0-w1-s1-v1:1',
        ],
    ]);

    $listRes = $this->actingAs($user1, 'sanctum')->getJson('/api/v1/app/moi/liens-courts');
    $listRes->assertStatus(200)
        ->assertJsonPath('total', 1);

    $slug = $listRes->json('elements.0.slug');

    // User 2 cannot delete it
    app('auth')->forgetGuards();
    $delUser2 = $this->actingAs($user2, 'sanctum')->deleteJson("/api/v1/app/moi/liens-courts/{$slug}");
    $delUser2->assertStatus(404);

    // User 1 can delete it
    app('auth')->forgetGuards();
    $delUser1 = $this->actingAs($user1, 'sanctum')->deleteJson("/api/v1/app/moi/liens-courts/{$slug}");
    $delUser1->assertStatus(204);

    expect(LienCourt::where('slug', $slug)->exists())->toBeFalse();
});

test('signaler une collection ou une annotation publique ou un lien court', function () {
    $user = User::factory()->create();
    $col = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection a signaler',
        'est_publique' => true,
    ]);

    $sigRes = $this->postJson('/api/v1/app/signalements', [
        'cible' => [
            'type' => 'collection',
            'id' => (string) $col->id,
        ],
        'motif' => 'Contenu inapproprié.',
    ]);

    $sigRes->assertStatus(201)
        ->assertJsonPath('cible.type', 'collection')
        ->assertJsonPath('cible.id', (string) $col->id)
        ->assertJsonPath('statut', 'en_attente');

    // Signalement d'un lien court
    $lien = LienCourt::create([
        'slug' => 'testslug',
        'utilisateur_id' => $user->id,
        'visites' => 0,
    ]);

    $sigLien = $this->postJson('/api/v1/app/signalements', [
        'cible' => [
            'type' => 'lien_court',
            'id' => 'testslug',
        ],
        'motif' => 'Lien trompeur.',
    ]);

    $sigLien->assertStatus(201)
        ->assertJsonPath('cible.type', 'lien_court')
        ->assertJsonPath('cible.id', 'testslug');
});

test('un membre qui signale deux fois le meme contenu recoit 200 avec son signalement existant', function () {
    $user = User::factory()->create();
    $col = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection a double signaler',
        'est_publique' => true,
    ]);

    $membre = User::factory()->create();

    $sig1 = $this->actingAs($membre, 'sanctum')->postJson('/api/v1/app/signalements', [
        'cible' => [
            'type' => 'collection',
            'id' => (string) $col->id,
        ],
        'motif' => 'Premier signalement.',
    ]);
    $sig1->assertStatus(201);
    $id1 = $sig1->json('id');

    $sig2 = $this->actingAs($membre, 'sanctum')->postJson('/api/v1/app/signalements', [
        'cible' => [
            'type' => 'collection',
            'id' => (string) $col->id,
        ],
        'motif' => 'Deuxième signalement identique.',
    ]);
    $sig2->assertStatus(200)
        ->assertJsonPath('id', $id1);

    // Et peut lister ses signalements
    $listRes = $this->actingAs($membre, 'sanctum')->getJson('/api/v1/app/moi/signalements');
    $listRes->assertStatus(200)
        ->assertJsonPath('total', 1);
});
