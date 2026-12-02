<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConnexionRequest;
use App\Http\Requests\Auth\InscriptionRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

final class AuthController extends Controller
{
    /**
     * V19 : Inscription d'un nouveau membre (route POST /app/auth/inscription).
     */
    public function inscription(InscriptionRequest $request): JsonResponse
    {
        // 1. Contrôler si les inscriptions sont ouvertes (A8)
        if (Reglage::lire('inscriptions_ouvertes', '1') !== '1') {
            return $this->erreur('ERR_REGISTRATION_CLOSED', null, 'Les inscriptions sont fermées.', 403);
        }

        $pseudo = (string) $request->validated('pseudo');
        $email = (string) $request->validated('email');

        // 2. Unicité de l'email et du pseudo (409)
        if (User::where('email', $email)->exists()) {
            return $this->erreur('ERR_ALREADY_EXISTS', 'email', 'Un compte utilise déjà cet email.', 409);
        }

        if (User::where('pseudo', $pseudo)->exists()) {
            return $this->erreur('ERR_ALREADY_EXISTS', 'pseudo', 'Ce pseudo est déjà pris.', 409);
        }

        // 3. Création de l'utilisateur
        /** @var User $user */
        $user = User::create([
            'pseudo' => $pseudo,
            'email' => $email,
            'password' => Hash::make((string) $request->validated('mot_de_passe')),
            'role' => 'membre',
            'derniere_connexion_le' => now(),
        ]);

        $jeton = $user->createToken('session')->plainTextToken;

        return response()->json([
            'jeton' => $jeton,
            'type' => 'Bearer',
            'utilisateur' => new UtilisateurResource($user),
        ], 201);
    }

    /**
     * M1 : Connexion d'un membre (route POST /app/auth/connexion).
     */
    public function connexion(ConnexionRequest $request): JsonResponse
    {
        $email = (string) $request->validated('email');
        $motDePasse = (string) $request->validated('mot_de_passe');

        $user = User::where('email', $email)->first();

        // Email inconnu ou mot de passe faux : même réponse 401 ERR_INVALID_CREDENTIALS
        if ($user === null || ! Hash::check($motDePasse, $user->password)) {
            return $this->erreur('ERR_INVALID_CREDENTIALS', null, 'Email ou mot de passe incorrect.', 401);
        }

        // Compte suspendu (A2) : 403 ERR_ACCOUNT_SUSPENDED
        if ($user->estSuspendu()) {
            return $this->erreur('ERR_ACCOUNT_SUSPENDED', null, 'Ce compte est suspendu.', 403);
        }

        $user->update(['derniere_connexion_le' => now()]);
        $jeton = $user->createToken('session')->plainTextToken;

        return response()->json([
            'jeton' => $jeton,
            'type' => 'Bearer',
            'utilisateur' => new UtilisateurResource($user),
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
