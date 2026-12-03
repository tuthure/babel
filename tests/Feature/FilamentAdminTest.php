<?php

declare(strict_types=1);

use App\Filament\Resources\Bibliotheques\Pages\ListBibliotheques;
use App\Filament\Resources\Signalements\Pages\ListSignalements;
use App\Filament\Resources\TexteBannis\Pages\CreateTexteBanni;
use App\Filament\Resources\TexteBannis\Pages\ListTexteBannis;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bibliotheque::locale();
});

test('un visiteur est redirige vers la page de connexion de ladministration', function () {
    $response = $this->get('/admin');

    $response->assertRedirect('/admin/login');

    $loginRes = $this->get('/admin/login');
    $loginRes->assertStatus(200)
        ->assertSee('css/filament/filament/app.css');
});

test('un membre simple ne peut pas acceder a ladministration', function () {
    $membre = User::factory()->create([
        'role' => 'membre',
    ]);

    $response = $this->actingAs($membre)->get('/admin');

    $response->assertStatus(403);
});

test('un administrateur actif peut acceder au panneau dadministration et a ses sections', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'suspendu_le' => null,
    ]);

    $this->actingAs($admin)->get('/admin')->assertStatus(200);
    $this->actingAs($admin)->get('/admin/signalements')->assertStatus(200);
    $this->actingAs($admin)->get('/admin/texte-bannis')->assertStatus(200);
    $this->actingAs($admin)->get('/admin/users')->assertStatus(200);
    $this->actingAs($admin)->get('/admin/reglages')->assertStatus(200);
});

test('un administrateur suspendu ne peut pas acceder au panneau dadministration', function () {
    $adminSuspendu = User::factory()->create([
        'role' => 'admin',
        'suspendu_le' => now(),
    ]);

    $response = $this->actingAs($adminSuspendu)->get('/admin');

    $response->assertStatus(403);
});

test('la ressource bibliotheques est en lecture seule dans ladministration', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'suspendu_le' => null,
    ]);

    $this->actingAs($admin)
        ->get('/admin/bibliotheques')
        ->assertStatus(200)
        ->assertSee("Synchroniser l'annuaire")
        ->assertDontSee('Créer');
});

test('un administrateur peut masquer un contenu signale ou rejeter un signalement', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $membre = User::factory()->create(['role' => 'membre']);

    $collection = Collection::create([
        'utilisateur_id' => $membre->id,
        'nom' => 'Collection litigieuse',
        'est_publique' => true,
    ]);

    $lienCourt = LienCourt::create([
        'slug' => 'sig-test-1',
        'utilisateur_id' => $membre->id,
        'visites' => 0,
    ]);

    $sigTraite = Signalement::create([
        'collection_id' => $collection->id,
        'auteur_id' => $membre->id,
        'motif' => 'Contenu inapproprié',
        'statut' => 'en_attente',
    ]);

    $sigRejete = Signalement::create([
        'lien_court_id' => $lienCourt->id,
        'auteur_id' => $membre->id,
        'motif' => 'Faux positif',
        'statut' => 'en_attente',
    ]);

    Livewire::actingAs($admin)
        ->test(ListSignalements::class)
        ->callTableAction('masquerContenu', $sigTraite)
        ->callTableAction('rejeter', $sigRejete);

    expect($collection->fresh()->masque_le)->not->toBeNull()
        ->and($sigTraite->fresh()->statut)->toBe('traite')
        ->and($sigTraite->fresh()->traite_par_id)->toBe($admin->id)
        ->and($sigTraite->fresh()->traite_le)->not->toBeNull()
        ->and($lienCourt->fresh()->masque_le)->toBeNull()
        ->and($sigRejete->fresh()->statut)->toBe('rejete')
        ->and($sigRejete->fresh()->traite_par_id)->toBe($admin->id);
});

test('un administrateur peut appliquer puis suspendre un texte banni', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $locale = Bibliotheque::locale();

    $texteBanni = TexteBanni::create([
        'texte' => 'contenu interdit',
        'empreinte' => TexteBanni::hacher('contenu interdit'),
        'motif' => 'Modération test',
        'origine_id' => $locale->id,
        'statut' => 'propose',
    ]);

    $component = Livewire::actingAs($admin)
        ->test(ListTexteBannis::class)
        ->callTableAction('appliquer', $texteBanni);

    expect($texteBanni->fresh()->statut)->toBe('applique')
        ->and($texteBanni->fresh()->decide_le)->not->toBeNull();

    $component->callTableAction('suspendre', $texteBanni->fresh());

    expect($texteBanni->fresh()->statut)->toBe('suspendu');
});

test('un administrateur peut creer un texte banni avec empreinte calculee automatiquement', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $locale = Bibliotheque::locale();

    Livewire::actingAs($admin)
        ->test(CreateTexteBanni::class)
        ->fillForm([
            'texte' => 'Mot Interdit !',
            'motif' => 'Test création',
            'origine_id' => $locale->id,
            'statut' => 'applique',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $cree = TexteBanni::where('texte', 'mot interdit')->first();

    expect($cree)->not->toBeNull()
        ->and($cree->empreinte)->toBe(TexteBanni::hacher('mot interdit'))
        ->and($cree->decide_le)->not->toBeNull();
});

test('un administrateur peut suspendre, reactiver et changer le role dun utilisateur', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $membre = User::factory()->create(['role' => 'membre']);

    $component = Livewire::actingAs($admin)
        ->test(ListUsers::class)
        ->callTableAction('suspendre', $membre);

    expect($membre->fresh()->suspendu_le)->not->toBeNull();

    $component->callTableAction('suspendre', $membre->fresh());
    expect($membre->fresh()->suspendu_le)->toBeNull();

    $component->callTableAction('changerRole', $membre->fresh());
    expect($membre->fresh()->role)->toBe('admin');
});

test('un administrateur peut synchroniser lannuaire et tester un pair depuis Filament', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $locale = Bibliotheque::locale();

    config([
        'babel.annuaire' => 'https://annuaire.test',
        'babel.secret_annonce' => 'secret_test',
        'app.url' => 'https://ma-biblio.ngrok-free.dev',
    ]);

    $pair = Bibliotheque::create([
        'identifiant' => 'pair-test',
        'nom' => 'Pair Test',
        'url_actuelle' => 'https://pair-test.ngrok-free.dev',
        'est_locale' => false,
        'etat' => 'inconnu',
        'echecs_consecutifs' => 2,
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://annuaire.test/api/v1/annonce' => Http::response([
            'bibliotheque' => [
                'identifiant' => $locale->identifiant,
                'nom' => $locale->nom,
                'url' => 'https://ma-biblio.ngrok-free.dev',
                'empreinte_cle' => str_repeat('a', 64),
                'derniere_annonce_le' => now()->toIso8601String(),
            ],
            'pairs' => [
                [
                    'identifiant' => 'pair-annuaire',
                    'nom' => 'Pair Annuaire',
                    'url' => 'https://pair-annuaire.ngrok-free.dev',
                    'empreinte_cle' => str_repeat('b', 64),
                    'en_ligne' => true,
                    'derniere_annonce_le' => now()->toIso8601String(),
                ],
            ],
            'avertissements' => [],
        ], 200),
        'https://pair-test.ngrok-free.dev/api/v1/identite' => Http::failedConnection(),
    ]);

    Livewire::actingAs($admin)
        ->test(ListBibliotheques::class)
        ->callAction('synchroniserAnnuaire')
        ->callTableAction('testerConnexion', $pair);

    expect(Bibliotheque::where('identifiant', 'pair-annuaire')->exists())->toBeTrue()
        ->and($pair->fresh()->echecs_consecutifs)->toBe(3)
        ->and($pair->fresh()->etat)->toBe('hors_ligne');
});
