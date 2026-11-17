<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

final class ProfilController extends Controller
{
    /**
     * M1 : Mon profil (route GET /app/moi).
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'id' => (string) $user->id,
            'pseudo' => $user->pseudo,
            'email' => $user->email,
            'role' => $user->role,
            'cree_le' => $user->created_at->toIso8601String(),
        ]);
    }

    /**
     * M9 : Modifier mon profil (route PATCH /app/moi).
     */
    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'pseudo' => ['sometimes', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'string', 'email'],
            'mot_de_passe' => ['sometimes', 'string', 'min:8'],
            'mot_de_passe_actuel' => ['sometimes', 'string'],
        ]);

        $veutChangerEmail = $request->has('email') && $request->input('email') !== $user->email;
        $veutChangerMdp = $request->has('mot_de_passe') && !empty($request->input('mot_de_passe'));

        // Changer l'email ou le mot de passe demande le mot de passe actuel (mot_de_passe_actuel)
        if ($veutChangerEmail || $veutChangerMdp) {
            $actuel = (string) $request->input('mot_de_passe_actuel', '');
            if ($actuel === '' || !Hash::check($actuel, $user->password)) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_CREDENTIALS',
                        'champ' => null,
                        'message' => 'Mot de passe actuel incorrect.',
                    ]],
                ], 401);
            }
        }

        // Unicité de l'email (409)
        if ($veutChangerEmail) {
            $nouvelEmail = (string) $request->input('email');
            if (User::where('email', $nouvelEmail)->where('id', '!=', $user->id)->exists()) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_ALREADY_EXISTS',
                        'champ' => 'email',
                        'message' => 'Un compte utilise déjà cet email.',
                    ]],
                ], 409);
            }
            $user->email = $nouvelEmail;
        }

        // Unicité du pseudo (409)
        if ($request->has('pseudo')) {
            $nouveauPseudo = (string) $request->input('pseudo');
            if ($nouveauPseudo !== $user->pseudo) {
                if (User::where('pseudo', $nouveauPseudo)->where('id', '!=', $user->id)->exists()) {
                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_ALREADY_EXISTS',
                            'champ' => 'pseudo',
                            'message' => 'Ce pseudo est déjà pris.',
                        ]],
                    ], 409);
                }
                $user->pseudo = $nouveauPseudo;
            }
        }

        if ($veutChangerMdp) {
            $user->password = Hash::make((string) $request->input('mot_de_passe'));
        }

        $user->save();

        return response()->json([
            'id' => (string) $user->id,
            'pseudo' => $user->pseudo,
            'email' => $user->email,
            'role' => $user->role,
            'cree_le' => $user->created_at->toIso8601String(),
        ]);
    }

    /**
     * M10 : Supprimer mon compte (route DELETE /app/moi).
     */
    public function destroy(Request $request): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (!$request->has('mot_de_passe') || empty($request->input('mot_de_passe'))) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'mot_de_passe',
                    'message' => 'Le mot de passe est obligatoire pour supprimer le compte.',
                ]],
            ], 422);
        }

        $motDePasse = (string) $request->input('mot_de_passe');
        if (!Hash::check($motDePasse, $user->password)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_CREDENTIALS',
                    'champ' => null,
                    'message' => 'Mot de passe incorrect.',
                ]],
            ], 401);
        }

        // Supprime le compte et ferme toutes ses sessions (Règle 19)
        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}
