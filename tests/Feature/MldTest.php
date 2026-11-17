<?php

declare(strict_types=1);

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('la bibliothèque locale est unique et récupérable via Bibliotheque::locale()', function () {
    $locale = Bibliotheque::locale();

    expect($locale->est_locale)->toBeTrue();
    expect($locale->identifiant)->toBe(config('babel.identifiant', 'locale'));
    expect(Bibliotheque::where('est_locale', true)->count())->toBe(1);
});

test('Adresse::trouverOuCreer calcule correctement les coordonnées et les empreintes SHA-256', function () {
    $adresseStr = '0-w1-s2-v3:4';
    $adresse = Adresse::trouverOuCreer($adresseStr);

    expect($adresse->hexagone)->toBe('0');
    expect($adresse->mur)->toBe(1);
    expect($adresse->etagere)->toBe(2);
    expect($adresse->volume)->toBe(3);
    expect($adresse->page)->toBe(4);
    expect($adresse->canonique())->toBe($adresseStr);
    expect($adresse->adresseLivre())->toBe('0-w1-s2-v3');
    expect($adresse->empreinte)->toBe(hash('sha256', $adresseStr));
    expect($adresse->empreinte_livre)->toBe(hash('sha256', '0-w1-s2-v3'));

    // Vérifier l'unicité : un deuxième appel renvoie la même entité
    $memeAdresse = Adresse::trouverOuCreer($adresseStr);
    expect($memeAdresse->id)->toBe($adresse->id);
});

test('un membre peut créer un marque-page, une collection ordonnée, une annotation et voter', function () {
    $user = User::factory()->create();
    $adresse1 = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $adresse2 = Adresse::trouverOuCreer('0-w1-s1-v1:2');

    // 1. Marque-page (Règle 7)
    $mp = MarquePage::create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse1->id,
        'titre' => 'Mon premier marque-page',
    ]);
    expect($mp->id)->not->toBeNull();

    // 2. Collection ordonnée (Règle 8)
    $col = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Ma Collection',
        'est_publique' => true,
    ]);
    CollectionPage::create([
        'collection_id' => $col->id,
        'position' => 1,
        'adresse_id' => $adresse1->id,
    ]);
    CollectionPage::create([
        'collection_id' => $col->id,
        'position' => 2,
        'adresse_id' => $adresse2->id,
    ]);
    expect($col->pages()->count())->toBe(2);
    expect($col->pages()->first()->adresse_id)->toBe($adresse1->id);

    // 3. Annotation (Règle 9)
    $annotation = Annotation::create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse1->id,
        'contenu' => 'Une page fascinante.',
        'est_publique' => true,
    ]);
    expect($annotation->id)->not->toBeNull();

    // 4. Vote (Règle 10)
    $vote = Vote::create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse1->id,
        'valeur' => 1,
    ]);
    expect($vote->valeur)->toBe(1);

    // 5. Suppression de compte (Règle 19 : cascade)
    $user->delete();
    expect(MarquePage::where('id', $mp->id)->exists())->toBeFalse();
    expect(Collection::where('id', $col->id)->exists())->toBeFalse();
    expect(CollectionPage::where('collection_id', $col->id)->exists())->toBeFalse();
    expect(Annotation::where('id', $annotation->id)->exists())->toBeFalse();
    expect(Vote::where('utilisateur_id', $user->id)->exists())->toBeFalse();
    // Les adresses, elles, restent bien en base (Règle 1)
    expect(Adresse::where('id', $adresse1->id)->exists())->toBeTrue();
});

test('un texte banni appliqué marque les adresses associées sans supprimer la page', function () {
    $biblio = Bibliotheque::locale();
    $texte = 'texte interdit';
    $banni = TexteBanni::create([
        'texte' => $texte,
        'empreinte' => TexteBanni::hacher($texte),
        'motif' => 'Contenu inapproprié',
        'origine_id' => $biblio->id,
        'statut' => 'applique',
        'decide_le' => now(),
    ]);

    $adresse = Adresse::trouverOuCreer('0-w1-s1-v1:1');
    $adresse->update(['texte_banni_id' => $banni->id]);

    expect($adresse->fresh()->estBannie())->toBeTrue();
    expect($adresse->fresh()->texteBanni->texte)->toBe($texte);
});

test('LienCourt génère un slug unique à 8 caractères', function () {
    $slug = LienCourt::genererSlug();
    expect(strlen($slug))->toBe(8);
});

test('Reglage permet la lecture et l écriture de paires clé valeur', function () {
    Reglage::ecrire('inscriptions_ouvertes', '0');
    expect(Reglage::lire('inscriptions_ouvertes'))->toBe('0');
    expect(Reglage::lire('inconnu', 'defaut'))->toBe('defaut');
});
