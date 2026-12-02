<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\LotPaginationRequest;
use App\Http\Requests\Signalement\StoreSignalementRequest;
use App\Http\Resources\SignalementResource;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class SignalementController extends Controller
{
    /**
     * V17 : Signaler un contenu publié (route POST /app/signalements).
     */
    public function store(StoreSignalementRequest $request): JsonResponse
    {
        $type = (string) $request->validated('cible.type');
        $idStr = (string) $request->validated('cible.id');
        $motif = (string) $request->validated('motif');

        $annotation = null;
        $collection = null;
        $lienCourt = null;

        if ($type === 'annotation') {
            $annotation = Annotation::find($idStr);
            if ($annotation === null || ! $annotation->est_publique || $annotation->masque_le !== null) {
                return $this->introuvable('cible.id', "Cette annotation n'existe pas ou n'est pas visible.");
            }
        } elseif ($type === 'collection') {
            $collection = Collection::find($idStr);
            if ($collection === null || ! $collection->estVisiblePubliquement()) {
                return $this->introuvable('cible.id', "Cette collection n'existe pas ou n'est pas visible.");
            }
        } else {
            $lienCourt = LienCourt::where('slug', $idStr)->first();
            if ($lienCourt === null || $lienCourt->masque_le !== null) {
                return $this->introuvable('cible.id', "Ce lien court n'existe pas ou est masqué.");
            }
        }

        /** @var User|null $user */
        $user = $request->user('sanctum');

        if ($user !== null) {
            $doublonQuery = Signalement::where('auteur_id', $user->id);
            if ($type === 'annotation') {
                $doublonQuery->where('annotation_id', $annotation->id);
            } elseif ($type === 'collection') {
                $doublonQuery->where('collection_id', $collection->id);
            } else {
                $doublonQuery->where('lien_court_id', $lienCourt->id);
            }

            $existant = $doublonQuery->first();
            if ($existant !== null) {
                return (new SignalementResource($existant))->response()->setStatusCode(200);
            }
        }

        $signalement = Signalement::create([
            'annotation_id' => $annotation?->id,
            'collection_id' => $collection?->id,
            'lien_court_id' => $lienCourt?->id,
            'auteur_id' => $user?->id,
            'motif' => $motif,
            'statut' => 'en_attente',
        ]);

        return (new SignalementResource($signalement))->response()->setStatusCode(201);
    }

    /**
     * V18 : Lister mes signalements (route GET /app/moi/signalements).
     */
    public function mesSignalements(LotPaginationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lot = $request->lot();
        $taille = $request->taille();

        $query = Signalement::with(['lienCourt'])
            ->where('auteur_id', $user->id)
            ->orderByDesc('created_at');

        $total = $query->count();
        $signalements = $query->skip(($lot - 1) * $taille)->take($taille)->get();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => SignalementResource::collection($signalements),
        ]);
    }
}
