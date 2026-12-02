<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profil\ModifierProfilRequest;
use App\Http\Requests\Profil\SupprimerProfilRequest;
use App\Http\Resources\UtilisateurResource;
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
    public function show(Request $request): UtilisateurResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UtilisateurResource($user);
    }

    /**
     * M9 : Modifier mon profil (route PATCH /app/moi).
     */
    public function update(ModifierProfilRequest $request): UtilisateurResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $veutChangerEmail = $request->has('email') && $request->validated('email') !== $user->email;
        $veutChangerMdp = $request->has('mot_de_passe') && filled($request->validated('mot_de_passe'));

        // Changer l'email ou le mot de passe demande le mot de passe actuel
        if ($veutChangerEmail || $veutChangerMdp) {
            $actuel = (string) $request->input('mot_de_passe_actuel', '');
            if ($actuel === '' || ! Hash::check($actuel, $user->password)) {
                return $this->erreur('ERR_INVALID_CREDENTIALS', null, 'Mot de passe actuel incorrect.', 401);
            }
        }

        // Unicité de l'email (409)
        if ($veutChangerEmail) {
            $nouvelEmail = (string) $request->validated('email');
            if (User::where('email', $nouvelEmail)->where('id', '!=', $user->id)->exists()) {
                return $this->erreur('ERR_ALREADY_EXISTS', 'email', 'Un compte utilise déjà cet email.', 409);
            }
            $user->email = $nouvelEmail;
        }

        // Unicité du pseudo (409)
        if ($request->has('pseudo')) {
            $nouveauPseudo = (string) $request->validated('pseudo');
            if ($nouveauPseudo !== $user->pseudo) {
                if (User::where('pseudo', $nouveauPseudo)->where('id', '!=', $user->id)->exists()) {
                    return $this->erreur('ERR_ALREADY_EXISTS', 'pseudo', 'Ce pseudo est déjà pris.', 409);
                }
                $user->pseudo = $nouveauPseudo;
            }
        }

        if ($veutChangerMdp) {
            $user->password = Hash::make((string) $request->validated('mot_de_passe'));
        }

        $user->save();

        return new UtilisateurResource($user);
    }

    /**
     * M10 : Supprimer mon compte (route DELETE /app/moi).
     */
    public function destroy(SupprimerProfilRequest $request): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $motDePasse = (string) $request->validated('mot_de_passe');
        if (! Hash::check($motDePasse, $user->password)) {
            return $this->erreur('ERR_INVALID_CREDENTIALS', null, 'Mot de passe incorrect.', 401);
        }

        // Supprime le compte et ferme toutes ses sessions (Règle 19)
        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}
