<?php

use Babel\Moteur\Erreur\ErreurMoteur;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1', // Préfixe imposé par le contrat
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');

        // Piège 1 : ne pas retirer les espaces en bord de ces champs (ni sur /lectures)
        $middleware->trimStrings(except: [
            'texte',
            'passage',
            'mot_de_passe',
            'mot_de_passe_actuel',
            fn (Request $request): bool => $request->is('api/v1/lectures'),
        ]);

        // Préserver les chaînes vides dans POST /lectures pour renvoyer l'erreur à leur place (B1)
        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request): bool => $request->is('api/v1/lectures'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });

        // 1. Erreurs renvoyées par le moteur Babel (F1, F2, F5)
        $exceptions->render(function (ErreurMoteur $e, Request $request) {
            $erreurs = $e->versTableau();
            $toutHorsLimites = collect($erreurs)->every(fn ($err) => ($err['code'] ?? '') === 'ERR_OUT_OF_BOUNDS');
            $statut = $toutHorsLimites ? 404 : 422;

            return response()->json(['erreurs' => $erreurs], $statut);
        });

        // 2. Erreurs de validation de requête
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $erreurs = [];
                foreach ($e->errors() as $champ => $messages) {
                    $erreurs[] = [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => $champ,
                        'message' => $messages[0] ?? 'Paramètre invalide.',
                    ];
                }

                return response()->json(['erreurs' => $erreurs], 422);
            }
        });

        // 3. Authentification manquante
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_UNAUTHENTICATED',
                        'champ' => null,
                        'message' => 'Connectez-vous pour continuer.',
                    ]],
                ], 401);
            }
        });

        // 4. Rate limiting / Quota
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $headers = $e->getHeaders();
                $retryAfter = $headers['Retry-After'] ?? 60;

                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_TOO_MANY_REQUESTS',
                        'champ' => null,
                        'message' => "Trop de requêtes, réessayez dans {$retryAfter} secondes.",
                    ]],
                ], 429, $headers);
            }
        });

        // 5. 404 introuvable
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => null,
                        'message' => 'Cette ressource n\'existe pas ou n\'est pas visible.',
                    ]],
                ], 404);
            }
        });

        // 6. Méthode non autorisée (405)
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_METHOD_NOT_ALLOWED',
                        'champ' => null,
                        'message' => 'Méthode HTTP non autorisée.',
                    ]],
                ], 405);
            }
        });
    })->create();
