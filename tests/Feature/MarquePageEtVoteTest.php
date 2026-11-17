<?php

declare(strict_types=1);

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('Marque-pages : accès refusé aux non connectés', function () {
    $this->getJson('/api/v1/app/moi/marque-pages')->assertStatus(401);
    $this->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:1'])->assertStatus(401);
    $this->patchJson('/api/v1/app/moi/marque-pages/1', ['titre' => 'Nouveau'])->assertStatus(401);
    $this->deleteJson('/api/v1/app/moi/marque-pages/1')->assertStatus(401);
});

test('Marque-pages : création, doublon 409, modification et suppression', function () {
    $user = User::create([
        'pseudo' => 'lecteur',
        'email' => 'lecteur@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $token = $user->createToken('test')->plainTextToken;

    $adresse = '0-w1-s1-v1:1';

    // 1. Création réussie (201)
    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/app/moi/marque-pages', [
            'adresse' => $adresse,
            'titre' => 'Page d\'ouverture',
        ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'id',
            'bibliotheque',
            'adresse',
            'titre',
            'a_convertir',
            'cree_le',
        ])
        ->assertJsonPath('adresse', $adresse)
        ->assertJsonPath('titre', 'Page d\'ouverture')
        ->assertJsonPath('a_convertir', false);

    $id = $response->json('id');

    // 2. Doublon refusé avec 409 ERR_ALREADY_EXISTS (règle 7)
    $doublon = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/app/moi/marque-pages', [
            'adresse' => $adresse,
        ]);

    $doublon->assertStatus(409)
        ->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS')
        ->assertJsonPath('erreurs.0.champ', 'adresse');

    // 3. Modification du titre (PATCH)
    $patchResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/app/moi/marque-pages/{$id}", [
            'titre' => 'Nouveau titre',
        ]);

    $patchResp->assertStatus(200)
        ->assertJsonPath('titre', 'Nouveau titre');

    // 4. Listing des marque-pages (GET)
    $listResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/app/moi/marque-pages');

    $listResp->assertStatus(200)
        ->assertJsonPath('total', 1)
        ->assertJsonPath('elements.0.id', (string) $id)
        ->assertJsonPath('elements.0.titre', 'Nouveau titre');

    // 5. Suppression (DELETE)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/app/moi/marque-pages/{$id}")
        ->assertStatus(204);

    // Vérifier suppression
    expect(MarquePage::find($id))->toBeNull();
});

test('Marque-pages : isolation entre membres', function () {
    $user1 = User::create([
        'pseudo' => 'membre1',
        'email' => 'm1@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $user2 = User::create([
        'pseudo' => 'membre2',
        'email' => 'm2@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);

    $adresse = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $mp1 = MarquePage::create([
        'utilisateur_id' => $user1->id,
        'adresse_id' => $adresse->id,
        'titre' => 'MP Membre 1',
    ]);

    $token2 = $user2->createToken('test')->plainTextToken;

    // user2 tente de modifier le marque-page de user1 -> 404
    $this->withHeader('Authorization', "Bearer {$token2}")
        ->patchJson("/api/v1/app/moi/marque-pages/{$mp1->id}", ['titre' => 'Piraté'])
        ->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');

    // user2 tente de supprimer le marque-page de user1 -> 404
    $this->withHeader('Authorization', "Bearer {$token2}")
        ->deleteJson("/api/v1/app/moi/marque-pages/{$mp1->id}")
        ->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
});

test('Marque-pages : filtres par bibliotheque et par livre', function () {
    $user = User::create([
        'pseudo' => 'lecteur',
        'email' => 'lecteur@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $token = $user->createToken('test')->plainTextToken;

    $adr1 = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $adr2 = Adresse::trouverOuCreer('0-w1-s1-v1:2'); // Même livre que adr1
    $adr3 = Adresse::trouverOuCreer('0-w2-s2-v2:1'); // Livre différent

    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr1->id, 'titre' => 'P1']);
    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr2->id, 'titre' => 'P2']);
    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr3->id, 'titre' => 'P3']);

    // Filtrer par le livre '0-w1-s1-v1' -> doit retourner 2 marque-pages
    $resp = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/app/moi/marque-pages?livre=0-w1-s1-v1');

    $resp->assertStatus(200)
        ->assertJsonPath('total', 2);
});

test('Votes : cycle complet voter +1, changer en -1, lister et retirer le vote', function () {
    $user = User::create([
        'pseudo' => 'critique',
        'email' => 'critique@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);
    $token = $user->createToken('test')->plainTextToken;
    $adresse = '0-w1-s1-v1:1';

    // 1. Voter +1
    $put1 = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/v1/app/pages/{$adresse}/vote", ['valeur' => 1]);

    $put1->assertStatus(200)
        ->assertJsonStructure(['bibliotheque', 'adresse', 'mon_vote', 'score'])
        ->assertJsonPath('mon_vote', 1)
        ->assertJsonPath('score', 1);

    // 2. Remplacer par -1 (règle 10 : un seul vote par membre)
    $put2 = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/v1/app/pages/{$adresse}/vote", ['valeur' => -1]);

    $put2->assertStatus(200)
        ->assertJsonPath('mon_vote', -1)
        ->assertJsonPath('score', -1);

    // 3. Valeur invalide (ex: 5) -> 422 ERR_INVALID_PARAMETER
    $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/v1/app/pages/{$adresse}/vote", ['valeur' => 5])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER');

    // 4. Lister mes votes (GET /app/moi/votes)
    $listVotes = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/app/moi/votes');

    $listVotes->assertStatus(200)
        ->assertJsonPath('total', 1)
        ->assertJsonPath('elements.0.valeur', -1);

    // 5. Retirer mon vote (DELETE)
    $deleteVote = $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/app/pages/{$adresse}/vote");

    $deleteVote->assertStatus(200)
        ->assertJsonPath('mon_vote', null)
        ->assertJsonPath('score', 0);

    // 6. Relister -> total 0
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/app/moi/votes')
        ->assertStatus(200)
        ->assertJsonPath('total', 0)
        ->assertJsonPath('elements', []);
});
