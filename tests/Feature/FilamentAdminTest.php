<?php

declare(strict_types=1);

use App\Models\Bibliotheque;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

test('un administrateur actif peut acceder au panneau dadministration', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'suspendu_le' => null,
    ]);

    $response = $this->actingAs($admin)->get('/admin');

    $response->assertStatus(200);
});

test('un administrateur suspendu ne peut pas acceder au panneau dadministration', function () {
    $adminSuspendu = User::factory()->create([
        'role' => 'admin',
        'suspendu_le' => now(),
    ]);

    $response = $this->actingAs($adminSuspendu)->get('/admin');

    $response->assertStatus(403);
});
