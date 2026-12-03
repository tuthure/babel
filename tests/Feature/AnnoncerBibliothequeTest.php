<?php

declare(strict_types=1);

use App\Models\Bibliotheque;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('babel:annoncer annonce la bibliotheque, synchronise les pairs et detecte un changement de cle', function () {
    $locale = Bibliotheque::locale();

    Bibliotheque::create([
        'identifiant' => 'pair-existant',
        'nom' => 'Pair Existant',
        'url_actuelle' => 'https://pair-existant.test',
        'est_locale' => false,
        'etat' => 'en_ligne',
        'empreinte_cle' => str_repeat('1', 64),
    ]);

    config([
        'babel.annuaire' => 'https://annuaire.test',
        'babel.secret_annonce' => 'secret_test',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://annuaire.test/api/v1/annonce' => Http::response([
            'bibliotheque' => [
                'identifiant' => $locale->identifiant,
                'nom' => $locale->nom,
                'url' => 'https://biblio.ngrok-free.dev',
                'empreinte_cle' => str_repeat('a', 64),
                'derniere_annonce_le' => now()->toIso8601String(),
            ],
            'pairs' => [
                [
                    'identifiant' => 'pair-existant',
                    'nom' => 'Pair Existant',
                    'url' => 'https://pair-existant.test',
                    'empreinte_cle' => str_repeat('2', 64),
                    'en_ligne' => true,
                    'derniere_annonce_le' => now()->toIso8601String(),
                ],
                [
                    'identifiant' => 'pair-eteint',
                    'nom' => 'Pair Éteint',
                    'url' => 'https://pair-eteint.test',
                    'empreinte_cle' => str_repeat('3', 64),
                    'en_ligne' => false,
                    'derniere_annonce_le' => now()->subHour()->toIso8601String(),
                ],
            ],
            'avertissements' => [],
        ], 200),
    ]);

    $this->artisan('babel:annoncer', ['--url' => 'https://biblio.ngrok-free.dev'])
        ->assertSuccessful();

    $pairExistant = Bibliotheque::where('identifiant', 'pair-existant')->first();
    $pairEteint = Bibliotheque::where('identifiant', 'pair-eteint')->first();

    expect($locale->fresh()->url_actuelle)->toBe('https://biblio.ngrok-free.dev')
        ->and($pairExistant)->not->toBeNull()
        ->and($pairExistant->empreinte_cle)->toBe(str_repeat('2', 64))
        ->and($pairExistant->cle_changee_le)->not->toBeNull()
        ->and($pairEteint)->not->toBeNull()
        ->and($pairEteint->etat)->toBe('hors_ligne');
});

test('babel:annoncer echoue proprement si lannuaire rejette lannonce', function () {
    config([
        'babel.annuaire' => 'https://annuaire.test',
        'babel.secret_annonce' => 'mauvais_secret',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://annuaire.test/api/v1/annonce' => Http::response([
            'erreurs' => [
                [
                    'code' => 'ERR_INVALID_ANNOUNCE_SECRET',
                    'champ' => null,
                    'message' => 'Secret invalide.',
                ],
            ],
        ], 401),
    ]);

    $this->artisan('babel:annoncer', ['--url' => 'https://biblio.ngrok-free.dev'])
        ->assertFailed();
});
