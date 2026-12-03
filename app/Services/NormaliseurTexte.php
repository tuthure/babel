<?php

declare(strict_types=1);

namespace App\Services;

final class NormaliseurTexte
{
    /**
     * Table de repli sans extension intl pour retirer accents et cédilles.
     *
     * @var array<string, string>
     */
    private const array ACCENTS_REPLI = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ĉ' => 'c', 'ċ' => 'c',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ĕ' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i', 'ī' => 'i', 'ĭ' => 'i', 'į' => 'i',
        'ñ' => 'n', 'ń' => 'n', 'ņ' => 'n', 'ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ō' => 'o', 'ŏ' => 'o', 'ő' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ũ' => 'u', 'ū' => 'u', 'ŭ' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u',
        'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y',
        'š' => 's', 'ś' => 's', 'ŝ' => 's', 'ş' => 's',
        'ž' => 'z', 'ź' => 'z', 'ż' => 'z',
        'ř' => 'r', 'ŕ' => 'r', 'ŗ' => 'r',
        'ť' => 't', 'ţ' => 't',
        'ď' => 'd', 'ğ' => 'g', 'ĝ' => 'g', 'ġ' => 'g', 'ģ' => 'g',
        'ĥ' => 'h', 'ĵ' => 'j', 'ķ' => 'k', 'ĺ' => 'l', 'ļ' => 'l', 'ľ' => 'l', 'ŀ' => 'l',
    ];

    /**
     * Lettres liées / digrammes latins développés à l'étape 2.
     *
     * @var array<string, string>
     */
    private const array LIGATURES = [
        'œ' => 'oe',
        'æ' => 'ae',
        'ß' => 'ss',
        'ø' => 'o',
        'ł' => 'l',
    ];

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

        // Étape 2a : suppression des accents et cédilles sans translittérer la ponctuation (ex. U+2026 « … » ne doit pas devenir « ... »)
        if (function_exists('transliterator_transliterate')) {
            $sansAccents = transliterator_transliterate('NFD; [:Nonspacing Mark:] Remove; NFC', $resultat);
            if ($sansAccents !== false) {
                $resultat = $sansAccents;
            }
        } elseif (class_exists(\Normalizer::class)) {
            $decompose = \Normalizer::normalize($resultat, \Normalizer::FORM_D);
            if ($decompose !== false) {
                $resultat = preg_replace('/\p{Mn}+/u', '', $decompose) ?? $decompose;
            }
        } else {
            $resultat = preg_replace('/\p{Mn}+/u', '', $resultat) ?? $resultat;
            $resultat = strtr($resultat, self::ACCENTS_REPLI);
        }

        // Étape 2b : développement des lettres liées
        $resultat = strtr($resultat, self::LIGATURES);

        // Étape 3 : remplacer tout caractère hors des 29 symboles par une espace
        $resultat = preg_replace('/[^a-z ,.]/u', ' ', $resultat) ?? '';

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
