<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Bibliotheque;
use Babel\Moteur\Interne\Adresse;
use Babel\Moteur\Interne\Constantes;
use Illuminate\Http\JsonResponse;

final class HasardController extends Controller
{
    /**
     * V9, F7 : Tirer une adresse de page au hasard (route GET /app/hasard).
     */
    public function __invoke(): JsonResponse
    {
        $constantes = Constantes::get();
        // Tirage uniforme entre 0 et N - 1
        $numero = gmp_random_range(gmp_init(0), gmp_sub($constantes->n, 1));
        $adresse = Adresse::ecrire($numero);

        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'adresse' => $adresse,
        ]);
    }
}
