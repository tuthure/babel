<?php

declare(strict_types=1);

use App\Services\NormaliseurTexte;

test('normalise correctement la phrase d exemple du cahier des charges', function () {
    $brut = "Où est passé l'été ?";
    $normalise = NormaliseurTexte::normaliser($brut);

    expect($normalise)->toBe('ou est passe l ete');
});

test('traite les ligatures et accents variés', function () {
    $brut = "L'Œuf de Pâques, le cœur et la forêt à Noël ! ÇA alors.";
    $normalise = NormaliseurTexte::normaliser($brut);

    expect($normalise)->toBe('l oeuf de paques, le coeur et la foret a noel ca alors.');
});

test('conserve les 29 symboles et remplace les sauts de ligne par des espaces', function () {
    $brut = "Bonjour\nmonde\r\n!\tDeuxième, ligne.";
    $normalise = NormaliseurTexte::normaliser($brut);

    expect($normalise)->toBe('bonjour monde deuxieme, ligne.');
});

test('en mode page, conserve les espaces consécutives et les espaces de bord', function () {
    $brut = "  Un   texte\naveec accents : été  ";
    $normalise = NormaliseurTexte::normaliser($brut, 'page');

    expect($normalise)->toBe('  un   texte aveec accents   ete  ');
});

test('remplace les points de suspension Unicode et la ponctuation hors alphabet par des espaces', function () {
    $brut = "pâte… Ça? bibliothèque Noé» possibles labyrinthe Ça«\ndéçu\ntous !";

    expect(NormaliseurTexte::normaliser($brut))
        ->toBe('pate ca bibliotheque noe possibles labyrinthe ca decu tous')
        ->and(NormaliseurTexte::normaliser('a…b—c–d€e«f»g', 'page'))
        ->toBe('a b c d e f g');
});
