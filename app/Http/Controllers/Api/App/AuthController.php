<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    /**
     * V19 : Inscription d'un nouveau membre (route POST /app/auth/inscription).
     */
    public function inscription(Request $request): JsonResponse
    {
        // 1. Contrôler si les inscriptions sont ouvertes (A8)
        if (Reglage::lire('inscriptions_ouvertes', '1') !== '1') {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_REGISTRATION_CLOSED',
                    'champ' => null,
                    'message' => 'Les inscriptions sont fermées.',
                ]],
            ], 403);
        }

        // 2. Validation de la forme
        $request->validate([
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ]);

        $pseudo = (string) $request->input('pseudo');
        $email = (string) $request->input('email');

        // 3. Unicité de l'email et du pseudo (409)
        if (User::where('email', $email)->exists()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'email',
                    'message' => 'Un compte utilise déjà cet email.',
                ]],
            ], 409);
        }

        if (User::where('pseudo', $pseudo)->exists()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'pseudo',
                    'message' => 'Ce pseudo est déjà pris.',
                ]],
            ], 409);
        }

        // 4. Création de l'utilisateur
        /** @var User $user */
        $user = User::create([
            'pseudo' => $pseudo,
            'email' => $email,
            'password' => Hash::make((string) $request->input('mot_de_passe')),
            'role' => 'membre',
            'derniere_connexion_le' => now(),
        ]);

        $jeton = $user->createToken('session')->plainTextToken;

        return response()->json([
            'jeton' => $jeton,
            'type' => 'Bearer',
            'utilisateur' => [
                'id' => (string) $user->id,
                'pseudo' => $user->pseudo,
                'email' => $user->email,
                'role' => $user->role,
                'cree_le' => $user->created_at->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * M1 : Connexion d'un membre (route POST /app/auth/connexion).
     */
    public function connexion(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ]);

        $email = (string) $request->input('email');
        $motDePasse = (string) $request->input('mot_de_passe');

        $user = User::where('email', $email)->first();

        // Email inconnu ou mot de passe faux : même réponse 401 ERR_INVALID_CREDENTIALS
        if ($user === null || !Hash::check($motDePasse, $user->password)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_CREDENTIALS',
                    'champ' => null,
                    'message' => 'Email ou mot de passe incorrect.',
                ]],
            ], 401);
        }

        // Compte suspendu (A2) : 403 ERR_ACCOUNT_SUSPENDED
        if ($user->estSuspendu()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ACCOUNT_SUSPENDED',
                    'champ' => null,
                    'message' => 'Ce compte est suspendu.',
                ]],
            ], 403);
        }

        $user->update(['derniere_connexion_le' => now()]);
        $jeton = $user->createToken('session')->plainTextToken;

        return response()->json([
            'jeton' => $jeton,
            'type' => 'Bearer',
            'utilisateur' => [
                'id' => (string) $user->id,
                'pseudo' => $user->pseudo,
                'email' => $user->email,
                'role' => $user->role,
                'cree_le' => $user->created_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * M1 : Déconnexion (route POST /app/auth/deconnexion).
     */
    public function deconnexion(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()->delete();

        return response()->noContent();
    }
}
