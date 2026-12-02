<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExigerJetonReseau
{
    /**
     * B5 : Contrôle l'en-tête Authorization: Bearer <jeton réseau> en temps constant.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tokenAttendu = (string) config('babel.network_token', '');
        $authHeader = $request->header('Authorization', '');

        $jetonRecu = null;
        if (preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches) === 1) {
            $jetonRecu = $matches[1];
        }

        if ($tokenAttendu === '' || $jetonRecu === null || ! hash_equals($tokenAttendu, $jetonRecu)) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_NETWORK_TOKEN',
                        'champ' => null,
                        'message' => 'Cette route est réservée aux bibliothèques du réseau.',
                    ],
                ],
            ], 401, [
                'WWW-Authenticate' => 'Bearer',
            ]);
        }

        return $next($request);
    }
}
