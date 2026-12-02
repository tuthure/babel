<?php

declare(strict_types=1);

use App\Models\Reglage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('POST /api/v1/app/auth/inscription crée un compte et renvoie un jeton de session (V19)', function () {
    $response = $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'balthazar',
        'email' => 'balthazar@babel.test',
        'mot_de_passe' => 'motdepasse123',
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'jeton',
            'type',
            'utilisateur' => ['id', 'pseudo', 'email', 'role', 'cree_le'],
        ])
        ->assertJson([
            'type' => 'Bearer',
            'utilisateur' => [
                'pseudo' => 'balthazar',
                'email' => 'balthazar@babel.test',
                'role' => 'membre',
            ],
        ]);

    expect(User::where('email', 'balthazar@babel.test')->exists())->toBeTrue();
});

test('POST /api/v1/app/auth/inscription renvoie 403 quand les inscriptions sont fermées', function () {
    Reglage::ecrire('inscriptions_ouvertes', '0');

    $response = $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'nouvel_utilisateur',
        'email' => 'nouveau@babel.test',
        'mot_de_passe' => 'motdepasse123',
    ]);

    $response->assertStatus(403)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_REGISTRATION_CLOSED'],
            ],
        ]);
});

test('POST /api/v1/app/auth/inscription renvoie 409 sur email ou pseudo déjà pris', function () {
    User::factory()->create([
        'pseudo' => 'existant',
        'email' => 'existant@babel.test',
    ]);

    // Même email
    $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'autre',
        'email' => 'existant@babel.test',
        'mot_de_passe' => 'motdepasse123',
    ])->assertStatus(409)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_ALREADY_EXISTS', 'champ' => 'email'],
            ],
        ]);

    // Même pseudo
    $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'existant',
        'email' => 'autre@babel.test',
        'mot_de_passe' => 'motdepasse123',
    ])->assertStatus(409)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_ALREADY_EXISTS', 'champ' => 'pseudo'],
            ],
        ]);
});

test('POST /api/v1/app/auth/connexion ouvre une session pour un membre (M1)', function () {
    $user = User::factory()->create([
        'email' => 'membre@babel.test',
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'membre@babel.test',
        'mot_de_passe' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'jeton',
            'type',
            'utilisateur' => ['id', 'pseudo', 'email', 'role', 'cree_le'],
        ])
        ->assertJson([
            'type' => 'Bearer',
            'utilisateur' => [
                'id' => (string) $user->id,
                'email' => 'membre@babel.test',
            ],
        ]);
});

test('POST /api/v1/app/auth/connexion renvoie 401 sur identifiants faux sans dire lequel', function () {
    User::factory()->create([
        'email' => 'bon@babel.test',
        'password' => Hash::make('bonmotdepasse'),
    ]);

    // Mauvais mot de passe
    $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'bon@babel.test',
        'mot_de_passe' => 'mauvaismotdepasse',
    ])->assertStatus(401)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_INVALID_CREDENTIALS'],
            ],
        ]);

    // Email inconnu
    $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'inconnu@babel.test',
        'mot_de_passe' => 'nimportequoi',
    ])->assertStatus(401)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_INVALID_CREDENTIALS'],
            ],
        ]);
});

test('POST /api/v1/app/auth/connexion renvoie 403 quand le compte est suspendu', function () {
    User::factory()->create([
        'email' => 'suspendu@babel.test',
        'password' => Hash::make('password123'),
        'suspendu_le' => now(),
    ]);

    $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'suspendu@babel.test',
        'mot_de_passe' => 'password123',
    ])->assertStatus(403)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_ACCOUNT_SUSPENDED'],
            ],
        ]);
});

test('GET /api/v1/app/moi renvoie le profil du membre connecté (M1)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/app/moi')
        ->assertOk()
        ->assertJson([
            'id' => (string) $user->id,
            'pseudo' => $user->pseudo,
            'email' => $user->email,
        ]);
});

test('POST /api/v1/app/auth/deconnexion révoque la session', function () {
    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $this->withHeaders(['Authorization' => "Bearer {$jeton}"])
        ->postJson('/api/v1/app/auth/deconnexion')
        ->assertNoContent();

    // Réinitialiser la garde auth pour simuler une nouvelle requête HTTP
    app('auth')->forgetGuards();

    // Le jeton n'est plus valide pour accéder à /app/moi
    $this->withHeaders(['Authorization' => "Bearer {$jeton}"])
        ->getJson('/api/v1/app/moi')
        ->assertStatus(401);
});

test('PATCH /api/v1/app/moi permet de modifier pseudo, email ou mot de passe (M9)', function () {
    $user = User::factory()->create([
        'password' => Hash::make('ancien_mdp'),
    ]);

    // 1. Modifier le pseudo (ne demande pas de mot de passe actuel)
    $this->actingAs($user)
        ->patchJson('/api/v1/app/moi', ['pseudo' => 'nouveau_pseudo'])
        ->assertOk()
        ->assertJson(['pseudo' => 'nouveau_pseudo']);

    expect($user->fresh()->pseudo)->toBe('nouveau_pseudo');

    // 2. Modifier l'email sans le bon mot de passe actuel -> 401
    $this->actingAs($user)
        ->patchJson('/api/v1/app/moi', [
            'email' => 'nouveau@babel.test',
            'mot_de_passe_actuel' => 'faux_mdp',
        ])
        ->assertStatus(401)
        ->assertJson([
            'erreurs' => [
                ['code' => 'ERR_INVALID_CREDENTIALS'],
            ],
        ]);

    // 3. Modifier l'email avec le bon mot de passe actuel -> 200
    $this->actingAs($user)
        ->patchJson('/api/v1/app/moi', [
            'email' => 'nouveau@babel.test',
            'mot_de_passe_actuel' => 'ancien_mdp',
        ])
        ->assertOk()
        ->assertJson(['email' => 'nouveau@babel.test']);

    expect($user->fresh()->email)->toBe('nouveau@babel.test');
});

test('DELETE /api/v1/app/moi supprime le compte avec mot de passe (M10, Règle 19)', function () {
    $user = User::factory()->create([
        'password' => Hash::make('mon_mdp_sur'),
    ]);

    // Faux mot de passe -> 401
    $this->actingAs($user)
        ->deleteJson('/api/v1/app/moi', ['mot_de_passe' => 'mauvais_mdp'])
        ->assertStatus(401);

    // Bon mot de passe -> 204 No Content et compte effacé
    $this->actingAs($user)
        ->deleteJson('/api/v1/app/moi', ['mot_de_passe' => 'mon_mdp_sur'])
        ->assertNoContent();

    expect(User::where('id', $user->id)->exists())->toBeFalse();
});
