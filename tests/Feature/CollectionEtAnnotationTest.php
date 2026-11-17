<?php

declare(strict_types=1);

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('Collections : cycle complet création, ajout de pages, réordonnancement, retrait et suppression', function () {
    $user = User::create([
        'pseudo' => 'curateur',
        'email' => 'curateur@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $token = $user->createToken('test')->plainTextToken;

    // 1. Créer une collection vide
    $createResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/app/moi/collections', [
            'nom' => 'Mes chefs-d\'œuvre',
            'description' => 'Pages sélectionnées',
            'est_publique' => false,
        ]);

    $createResp->assertStatus(201)
        ->assertJsonStructure([
            'id',
            'nom',
            'description',
            'est_publique',
            'masquee',
            'nombre_pages',
            'cree_le',
            'maj_le',
            'pages',
        ])
        ->assertJsonPath('nom', 'Mes chefs-d\'œuvre')
        ->assertJsonPath('nombre_pages', 0)
        ->assertJsonPath('pages', []);

    $colId = $createResp->json('id');

    // 2. Ajouter une première page
    $addP1 = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/v1/app/moi/collections/{$colId}/pages", [
            'adresse' => '0-w1-s1-v1:1',
        ]);

    $addP1->assertStatus(200)
        ->assertJsonPath('nombre_pages', 1)
        ->assertJsonPath('pages.0.position', 1)
        ->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:1');

    // 3. Ajouter une deuxième page à la fin
    $addP2 = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/v1/app/moi/collections/{$colId}/pages", [
            'adresse' => '0-w1-s1-v1:2',
        ]);

    $addP2->assertStatus(200)
        ->assertJsonPath('nombre_pages', 2)
        ->assertJsonPath('pages.1.position', 2)
        ->assertJsonPath('pages.1.adresse', '0-w1-s1-v1:2');

    // 4. Insérer une page en position 1 (décalant les autres)
    $addP3 = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/v1/app/moi/collections/{$colId}/pages", [
            'adresse' => '0-w1-s1-v1:3',
            'position' => 1,
        ]);

    $addP3->assertStatus(200)
        ->assertJsonPath('nombre_pages', 3)
        ->assertJsonPath('pages.0.position', 1)
        ->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:3')
        ->assertJsonPath('pages.1.position', 2)
        ->assertJsonPath('pages.1.adresse', '0-w1-s1-v1:1')
        ->assertJsonPath('pages.2.position', 3)
        ->assertJsonPath('pages.2.adresse', '0-w1-s1-v1:2');

    // 5. Réordonner les pages (PUT)
    $orderResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/v1/app/moi/collections/{$colId}/pages", [
            'pages' => [
                ['adresse' => '0-w1-s1-v1:2'],
                ['adresse' => '0-w1-s1-v1:3'],
                ['adresse' => '0-w1-s1-v1:1'],
            ],
        ]);

    $orderResp->assertStatus(200)
        ->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:2')
        ->assertJsonPath('pages.1.adresse', '0-w1-s1-v1:3')
        ->assertJsonPath('pages.2.adresse', '0-w1-s1-v1:1');

    // 6. Retirer une page (DELETE /pages/2)
    $deletePageResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/app/moi/collections/{$colId}/pages/2");

    $deletePageResp->assertStatus(200)
        ->assertJsonPath('nombre_pages', 2)
        ->assertJsonPath('pages.0.position', 1)
        ->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:2')
        ->assertJsonPath('pages.1.position', 2)
        ->assertJsonPath('pages.1.adresse', '0-w1-s1-v1:1');

    // 7. Modifier la collection (PATCH)
    $patchResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/app/moi/collections/{$colId}", [
            'nom' => 'Titre Modifié',
            'est_publique' => true,
        ]);

    $patchResp->assertStatus(200)
        ->assertJsonPath('nom', 'Titre Modifié')
        ->assertJsonPath('est_publique', true);

    // 8. Lister mes collections (GET)
    $listResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/app/moi/collections');

    $listResp->assertStatus(200)
        ->assertJsonPath('total', 1)
        ->assertJsonPath('elements.0.id', (string) $colId)
        ->assertJsonPath('elements.0.nombre_pages', 2);

    // 9. Supprimer la collection (DELETE)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/app/moi/collections/{$colId}")
        ->assertStatus(204);

    expect(Collection::find($colId))->toBeNull();
});

test('Collections : isolation entre membres', function () {
    $user1 = User::create([
        'pseudo' => 'auteur1',
        'email' => 'a1@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $user2 = User::create([
        'pseudo' => 'auteur2',
        'email' => 'a2@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);

    $col1 = Collection::create([
        'utilisateur_id' => $user1->id,
        'nom' => 'Collection Privée',
        'est_publique' => false,
    ]);

    $token2 = $user2->createToken('test')->plainTextToken;

    // Tentatives d'accès par user2 -> 404
    $this->withHeader('Authorization', "Bearer {$token2}")
        ->getJson("/api/v1/app/moi/collections/{$col1->id}")
        ->assertStatus(404);

    $this->withHeader('Authorization', "Bearer {$token2}")
        ->patchJson("/api/v1/app/moi/collections/{$col1->id}", ['nom' => 'Piratée'])
        ->assertStatus(404);

    $this->withHeader('Authorization', "Bearer {$token2}")
        ->deleteJson("/api/v1/app/moi/collections/{$col1->id}")
        ->assertStatus(404);
});

test('Annotations : cycle complet création, modification, listing et suppression', function () {
    $user = User::create([
        'pseudo' => 'annotateur',
        'email' => 'annotateur@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $token = $user->createToken('test')->plainTextToken;

    $adresse = '0-w1-s1-v1:1';

    // 1. Créer une annotation
    $createResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/app/moi/annotations', [
            'adresse' => $adresse,
            'contenu' => 'Ma première annotation sur Babel',
            'est_publique' => true,
        ]);

    $createResp->assertStatus(201)
        ->assertJsonStructure([
            'id',
            'bibliotheque',
            'adresse',
            'contenu',
            'est_publique',
            'masquee',
            'a_convertir',
            'auteur' => ['pseudo'],
            'est_a_moi',
            'cree_le',
            'maj_le',
        ])
        ->assertJsonPath('contenu', 'Ma première annotation sur Babel')
        ->assertJsonPath('est_publique', true)
        ->assertJsonPath('est_a_moi', true);

    $id = $createResp->json('id');

    // 2. Modifier l'annotation (PATCH)
    $patchResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/app/moi/annotations/{$id}", [
            'contenu' => 'Contenu modifié',
            'est_publique' => false,
        ]);

    $patchResp->assertStatus(200)
        ->assertJsonPath('contenu', 'Contenu modifié')
        ->assertJsonPath('est_publique', false);

    // 3. Lister mes annotations (GET)
    $listResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/app/moi/annotations');

    $listResp->assertStatus(200)
        ->assertJsonPath('total', 1)
        ->assertJsonPath('elements.0.id', (string) $id)
        ->assertJsonPath('elements.0.contenu', 'Contenu modifié');

    // 4. Supprimer l'annotation (DELETE)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/app/moi/annotations/{$id}")
        ->assertStatus(204);

    expect(Annotation::find($id))->toBeNull();
});

test('Annotations : validation et isolation', function () {
    $user1 = User::create([
        'pseudo' => 'user1',
        'email' => 'u1@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $user2 = User::create([
        'pseudo' => 'user2',
        'email' => 'u2@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);

    $adr = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $annot1 = Annotation::create([
        'utilisateur_id' => $user1->id,
        'adresse_id' => $adr->id,
        'contenu' => 'Note intime',
        'est_publique' => false,
    ]);

    $token1 = $user1->createToken('test')->plainTextToken;
    $token2 = $user2->createToken('test')->plainTextToken;

    // Erreur de validation : contenu vide -> 422
    $this->withHeader('Authorization', "Bearer {$token1}")
        ->postJson('/api/v1/app/moi/annotations', [
            'adresse' => '0-w1-s1-v1:1',
            'contenu' => '',
            'est_publique' => true,
        ])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER');

    app('auth')->forgetGuards();

    // Isolation : user2 tente de modifier l'annotation de user1 -> 404
    $this->withHeader('Authorization', "Bearer {$token2}")
        ->patchJson("/api/v1/app/moi/annotations/{$annot1->id}", ['contenu' => 'Hack'])
        ->assertStatus(404);

    app('auth')->forgetGuards();

    // Isolation : user2 tente de supprimer l'annotation de user1 -> 404
    $this->withHeader('Authorization', "Bearer {$token2}")
        ->deleteJson("/api/v1/app/moi/annotations/{$annot1->id}")
        ->assertStatus(404);
});
