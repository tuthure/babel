<?php

declare(strict_types=1);

namespace App\Services;

final class NormaliseurTexte
{
    /**
     * Règle de normalisation commune F3 (cahier des charges et contrat OpenAPI).
     *
     * 1. passer en minuscules ;
     * 2. retirer les accents et la cédille (é -> e, ç -> c), développer les lettres liées (œ -> oe, æ -> ae) ;
     * 3. remplacer tout caractère hors des 29 symboles (a-z, espace, virgule, point) par une espace, saut de ligne compris ;
     * 4. réduire les espaces consécutives à une seule (sauf en mode page) ;
     * 5. retirer les espaces du début et de la fin (sauf en mode page).
     *
     * @param  string  $texte  Le texte brut
     * @param  string  $mode  Le mode de recherche ('exact', 'bruit' ou 'page')
     * @return string Le texte normalisé
     */
    public static function normaliser(string $texte, string $mode = 'exact'): string
    {
        // Étape 1 : minuscules
        $resultat = mb_strtolower($texte, 'UTF-8');

        // Étape 2 : ligatures & suppression des accents / cédilles
        $resultat = str_replace(
            ['œ', 'æ', 'Œ', 'Æ'],
            ['oe', 'ae', 'oe', 'ae'],
            $resultat
        );

        if (function_exists('transliterator_transliterate')) {
            $translit = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $resultat);
            if ($translit !== false) {
                $resultat = $translit;
            }
        } else {
            $iconv = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $resultat);
            if ($iconv !== false) {
                $resultat = $iconv;
            }
        }

        // Étape 3 : remplacer tout caractère hors des 29 symboles par une espace
        $resultat = preg_replace('/[^a-z,.]/u', ' ', $resultat) ?? '';

        // En mode page, on s'arrête à l'étape 3
        if ($mode === 'page') {
            return $resultat;
        }

        // Étape 4 : réduire les espaces successives
        $resultat = preg_replace('/ +/', ' ', $resultat) ?? '';

        // Étape 5 : trim début et fin
        return trim($resultat);
    }
}
