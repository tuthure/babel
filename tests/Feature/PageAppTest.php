<?php

declare(strict_types=1);

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Initialiser la bibliothèque locale
    Bibliotheque::locale();
});

test('GET /app/infos retourne la configuration complète requise par OpenAPI', function () {
    $response = $this->getJson('/api/v1/app/infos');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'identifiant',
            'nom',
            'description',
            'empreinte_cle',
            'algorithme',
            'contrat',
            'application_web',
            'inscriptions_ouvertes',
            'constantes' => [
                'alphabet',
                'longueur_page',
                'murs',
                'etageres',
                'volumes',
                'pages',
                'longueur_max_hexagone',
                'dernier_hexagone',
            ],
            'limites' => [
                'taille_lot_max',
                'annotation_max',
                'motif_signalement_max',
                'nom_collection_max',
                'description_collection_max',
                'pseudo_max',
                'mot_de_passe_min',
                'duree_lien_visiteur_jours',
                'import_max_octets',
            ],
            'reseau' => [
                'delai_pair_ms',
            ],
            'temps_reel',
        ]);

    $data = $response->json();
    expect($data['algorithme'])->toBe('babel-moteur/v1')
        ->and($data['constantes']['alphabet'])->toBe('abcdefghijklmnopqrstuvwxyz ,.')
        ->and($data['constantes']['longueur_page'])->toBe(3200)
        ->and($data['limites']['annotation_max'])->toBe(2000)
        ->and($data['reseau']['delai_pair_ms'])->toBe(2000)
        ->and($data['inscriptions_ouvertes'])->toBeTrue();

    // Tester changement de réglage inscriptions fermées
    Reglage::ecrire('inscriptions_ouvertes', '0');
    $this->getJson('/api/v1/app/infos')
        ->assertStatus(200)
        ->assertJsonPath('inscriptions_ouvertes', false);
});

test('GET /app/hasard tire une adresse valide et lisible', function () {
    $response = $this->getJson('/api/v1/app/hasard');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'bibliotheque',
            'adresse',
        ]);

    $adresse = $response->json('adresse');
    /** @var Moteur $moteur */
    $moteur = app(Moteur::class);
    $texte = $moteur->lire($adresse);

    expect(strlen($texte))->toBe(3200);
});

test('GET /app/pages/{adresse} permet la lecture locale par un visiteur', function () {
    $adresse = '0-w1-s1-v1:1';
    $response = $this->getJson("/api/v1/app/pages/{$adresse}");

    $response->assertStatus(200)
        ->assertJsonStructure([
            'bibliotheque',
            'adresse',
            'adresse_livre',
            'texte',
            'score',
            'mon_vote',
            'marque_page',
            'annotations',
        ]);

    $data = $response->json();
    expect($data['adresse'])->toBe($adresse)
        ->and($data['adresse_livre'])->toBe('0-w1-s1-v1')
        ->and(strlen($data['texte']))->toBe(3200)
        ->and($data['score'])->toBe(0)
        ->and($data['mon_vote'])->toBeNull()
        ->and($data['marque_page'])->toBeNull()
        ->and($data['annotations'])->toBeArray();
});

test('GET /app/pages/{adresse} rejette une adresse malformée avec 422', function () {
    $response = $this->getJson('/api/v1/app/pages/adresse-invalide');

    $response->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX');
});

test('GET /app/pages/{adresse} rejette une adresse hors limites avec 404', function () {
    // mur 9 hors limites (1 à 4)
    $response = $this->getJson('/api/v1/app/pages/0-w9-s1-v1:1');

    $response->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS');
});

test('GET /app/pages/{adresse} enrichit la réponse pour un membre connecté (votes, marque-page, annotations)', function () {
    $user1 = User::create([
        'pseudo' => 'borges',
        'email' => 'borges@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);

    $user2 = User::create([
        'pseudo' => 'bioy',
        'email' => 'bioy@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);

    $adresseStr = '0-w1-s1-v1:1';
    $adresseModel = Adresse::trouverOuCreer($adresseStr);

    // user1 a voté +1
    Vote::create([
        'utilisateur_id' => $user1->id,
        'adresse_id' => $adresseModel->id,
        'valeur' => 1,
    ]);

    // user1 a mis un marque-page
    $mp = MarquePage::create([
        'utilisateur_id' => $user1->id,
        'adresse_id' => $adresseModel->id,
        'titre' => 'Le début',
    ]);

    // user1 a une annotation privée
    $annotPrivee = Annotation::create([
        'utilisateur_id' => $user1->id,
        'adresse_id' => $adresseModel->id,
        'contenu' => 'Note privée de borges',
        'est_publique' => false,
    ]);

    // user2 a une annotation publique
    $annotPublique = Annotation::create([
        'utilisateur_id' => $user2->id,
        'adresse_id' => $adresseModel->id,
        'contenu' => 'Note publique de bioy',
        'est_publique' => true,
    ]);

    // user2 a une annotation masquée
    $annotMasquee = Annotation::create([
        'utilisateur_id' => $user2->id,
        'adresse_id' => $adresseModel->id,
        'contenu' => 'Note masquée de bioy',
        'est_publique' => true,
        'masque_le' => now(),
    ]);

    // Appel avec le compte de user1 (borges)
    $token = $user1->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/v1/app/pages/{$adresseStr}");

    $response->assertStatus(200);
    $data = $response->json();

    expect($data['score'])->toBe(2) // 1 vote + 1 marque-page
        ->and($data['mon_vote'])->toBe(1)
        ->and($data['marque_page'])->toBe([
            'id' => (string) $mp->id,
            'titre' => 'Le début',
        ]);

    // borges doit voir sa propre annotation privée ET l'annotation publique de bioy, mais PAS l'annotation masquée de bioy
    $contenus = collect($data['annotations'])->pluck('contenu')->all();
    expect($contenus)->toContain('Note privée de borges')
        ->and($contenus)->toContain('Note publique de bioy')
        ->and($contenus)->not->toContain('Note masquée de bioy');

    $annotBorges = collect($data['annotations'])->firstWhere('contenu', 'Note privée de borges');
    expect($annotBorges['est_a_moi'])->toBeTrue()
        ->and($annotBorges['est_publique'])->toBeFalse();

    $annotBioy = collect($data['annotations'])->firstWhere('contenu', 'Note publique de bioy');
    expect($annotBioy['est_a_moi'])->toBeFalse()
        ->and($annotBioy['est_publique'])->toBeTrue();
});

test('GET /app/pages/{adresse} masque les annotations publiques si un texte banni est présent', function () {
    $user1 = User::create([
        'pseudo' => 'borges',
        'email' => 'borges@babel.test',
        'password' => 'secret1234',
        'role' => 'membre',
    ]);

    $adresseStr = '0-w1-s1-v1:1';
    /** @var Moteur $moteur */
    $moteur = app(Moteur::class);
    $textePage = $moteur->lire($adresseStr);
    $morceau = substr($textePage, 10, 20);

    // Créer un texte banni avec ce morceau
    $banni = TexteBanni::create([
        'texte' => $morceau,
        'empreinte' => hash('sha256', $morceau),
        'motif' => 'Texte interdit',
        'statut' => 'applique',
        'origine_id' => Bibliotheque::locale()->id,
    ]);

    $adresseModel = Adresse::trouverOuCreer($adresseStr);

    Annotation::create([
        'utilisateur_id' => $user1->id,
        'adresse_id' => $adresseModel->id,
        'contenu' => 'Commentaire sous page bannie',
        'est_publique' => true,
    ]);

    // Un visiteur anonyme ne doit voir AUCUNE annotation sur une page bannie
    $visiteurResp = $this->getJson("/api/v1/app/pages/{$adresseStr}");
    $visiteurResp->assertStatus(200);
    expect($visiteurResp->json('annotations'))->toBeEmpty();

    // L'auteur lui-même voit son annotation mais avec masquee=true
    $token = $user1->createToken('test')->plainTextToken;
    $auteurResp = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/v1/app/pages/{$adresseStr}");
    $auteurResp->assertStatus(200);
    $annots = $auteurResp->json('annotations');
    expect($annots)->toHaveCount(1)
        ->and($annots[0]['masquee'])->toBeTrue()
        ->and($annots[0]['est_a_moi'])->toBeTrue();
});

test('GET /app/pages/{adresse}?bibliotheque=... interroge un pair distant avec succès', function () {
    Bibliotheque::create([
        'identifiant' => 'voisine',
        'nom' => 'Bibliothèque Voisine',
        'url_actuelle' => 'http://voisine.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    $adresseStr = '0-w1-s1-v1:1';
    $fauxTexte = str_repeat('a', 3200);

    Http::fake([
        'http://voisine.test/api/v1/pages/*' => Http::response([
            'bibliotheque' => 'voisine',
            'adresse' => $adresseStr,
            'texte' => $fauxTexte,
        ], 200),
    ]);

    $response = $this->getJson("/api/v1/app/pages/{$adresseStr}?bibliotheque=voisine");

    $response->assertStatus(200)
        ->assertJsonPath('bibliotheque', 'voisine')
        ->assertJsonPath('texte', $fauxTexte);
});

test('GET /app/pages/{adresse}?bibliotheque=... renvoie 404 si la bibliothèque est inconnue', function () {
    $response = $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=inconnue');

    $response->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
});

test('GET /app/pages/{adresse}?bibliotheque=... renvoie 502 si le pair est injoignable', function () {
    $pair = Bibliotheque::create([
        'identifiant' => 'voisine',
        'nom' => 'Bibliothèque Voisine',
        'url_actuelle' => 'http://voisine.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    Http::fake([
        'http://voisine.test/api/v1/pages/*' => Http::response([], 500),
    ]);

    $response = $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine');

    $response->assertStatus(502)
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

    expect($pair->fresh()->echecs_consecutifs)->toBe(1);
});

test('GET /app/pages/{adresse}?bibliotheque=... renvoie 503 si le pair est occupé', function () {
    Bibliotheque::create([
        'identifiant' => 'voisine',
        'nom' => 'Bibliothèque Voisine',
        'url_actuelle' => 'http://voisine.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
    ]);

    Http::fake([
        'http://voisine.test/api/v1/pages/*' => Http::response([], 429, ['Retry-After' => '15']),
    ]);

    $response = $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine');

    $response->assertStatus(503)
        ->assertHeader('Retry-After', '15')
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_BUSY');
});
