<?php

declare(strict_types=1);

use Babel\Moteur\Moteur;

test('GET /api/v1/identite renvoie l identité conforme de la bibliothèque (B6)', function () {
    $response = $this->getJson('/api/v1/identite');

    $response->assertOk()
        ->assertJsonStructure([
            'identifiant',
            'nom',
            'description',
            'empreinte_cle',
            'algorithme',
            'contrat',
            'application_web',
        ])
        ->assertJson([
            'algorithme' => 'babel-moteur/v1',
            'contrat' => '1.1.0',
        ]);

    $data = $response->json();
    expect($data['empreinte_cle'])->toHaveLength(64);
});

test('GET /api/v1/pages/{adresse} renvoie le texte d une page valide (B1, F1)', function () {
    $adresse = '0-w1-s1-v1:1';
    $response = $this->getJson("/api/v1/pages/{$adresse}");

    $response->assertOk()
        ->assertJsonStructure([
            'bibliotheque',
            'adresse',
            'texte',
        ])
        ->assertJson([
            'adresse' => $adresse,
        ]);

    $data = $response->json();
    expect(mb_strlen($data['texte'], 'UTF-8'))->toBe(Moteur::LONGUEUR_PAGE);
});

test('GET /api/v1/pages/{adresse} refuse une adresse de livre sans page (422)', function () {
    $adresseLivre = '0-w1-s1-v1';
    $response = $this->getJson("/api/v1/pages/{$adresseLivre}");

    $response->assertStatus(422)
        ->assertJson([
            'erreurs' => [
                [
                    'code' => 'ERR_INVALID_ADDRESS_SYNTAX',
                    'champ' => 'page',
                ],
            ],
        ]);
});

test('GET /api/v1/pages/{adresse} renvoie 422 sur une adresse mal formée', function () {
    $response = $this->getJson('/api/v1/pages/hex-invalide');

    $response->assertStatus(422)
        ->assertJsonStructure([
            'erreurs' => [
                ['code', 'champ', 'message'],
            ],
        ]);
});

test('GET /api/v1/pages/{adresse} renvoie 404 quand la page est hors limites', function () {
    // Mur 9 n'existe pas (murs 1 à 4)
    $response = $this->getJson('/api/v1/pages/0-w9-s1-v1:1');

    $response->assertStatus(404)
        ->assertJson([
            'erreurs' => [
                [
                    'code' => 'ERR_OUT_OF_BOUNDS',
                    'champ' => 'mur',
                ],
            ],
        ]);
});

test('POST /api/v1/lectures lit plusieurs pages en un seul appel (B1)', function () {
    $response = $this->postJson('/api/v1/lectures', [
        'adresses' => [
            '0-w1-s1-v1:1',
            '', // Chaîne vide : erreur de syntaxe à sa place, statut 200
            '0-w9-s1-v1:1', // Erreur out of bounds
        ],
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'bibliotheque',
            'elements' => [
                ['adresse', 'texte', 'erreurs'],
                ['adresse', 'texte', 'erreurs'],
                ['adresse', 'texte', 'erreurs'],
            ],
        ]);

    $elements = $response->json('elements');
    expect($elements[0]['texte'])->not->toBeNull();
    expect($elements[0]['erreurs'])->toBeNull();

    expect($elements[1]['adresse'])->toBe('');
    expect($elements[1]['texte'])->toBeNull();
    expect($elements[1]['erreurs'][0]['code'])->toBe('ERR_INVALID_ADDRESS_SYNTAX');

    expect($elements[2]['texte'])->toBeNull();
    expect($elements[2]['erreurs'][0]['code'])->toBe('ERR_OUT_OF_BOUNDS');
});

test('POST /api/v1/recherches cherche un texte et renvoie son adresse (B2, F2)', function () {
    $response = $this->postJson('/api/v1/recherches', [
        'texte' => "Où est passé l'été ?",
        'mode' => 'exact',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'bibliotheque',
            'texte_normalise',
            'mode',
            'adresse',
        ])
        ->assertJson([
            'texte_normalise' => 'ou est passe l ete',
            'mode' => 'exact',
        ]);

    $adresseTrouvee = $response->json('adresse');

    // Vérification de la garantie F2 : la page lue à cette adresse contient le texte cherché
    $pageResponse = $this->getJson("/api/v1/pages/{$adresseTrouvee}");
    $pageResponse->assertOk();
    expect($pageResponse->json('texte'))->toContain('ou est passe l ete');
});

test('POST /api/v1/recherches valide le mode (ERR_UNKNOWN_MODE)', function () {
    $response = $this->postJson('/api/v1/recherches', [
        'texte' => 'Bonjour',
        'mode' => 'inconnu',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'erreurs' => [
                [
                    'code' => 'ERR_UNKNOWN_MODE',
                    'champ' => 'mode',
                ],
            ],
        ]);
});

test('POST /api/v1/recherches valide le texte vide (ERR_EMPTY_QUERY)', function () {
    // Texte avec uniquement des caractères hors alphabet qui disparaissent à la normalisation
    $response = $this->postJson('/api/v1/recherches', [
        'texte' => '?!?#@',
        'mode' => 'exact',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'erreurs' => [
                [
                    'code' => 'ERR_EMPTY_QUERY',
                    'champ' => 'texte',
                ],
            ],
        ]);
});

test('POST /api/v1/recherches valide la longueur en mode page (ERR_INVALID_PAGE_LENGTH)', function () {
    $response = $this->postJson('/api/v1/recherches', [
        'texte' => 'texte trop court pour une page',
        'mode' => 'page',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'erreurs' => [
                [
                    'code' => 'ERR_INVALID_PAGE_LENGTH',
                    'champ' => 'texte',
                ],
            ],
        ]);
});
