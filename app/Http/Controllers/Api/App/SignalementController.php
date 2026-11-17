<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SignalementController extends Controller
{
    /**
     * V17 : Signaler un contenu publié (route POST /app/signalements).
     */
    public function store(Request $request): JsonResponse
    {
        $cible = $request->input('cible');
        if (!is_array($cible)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'cible',
                    'message' => 'La cible est obligatoire et doit être un objet.',
                ]],
            ], 422);
        }

        $type = $cible['type'] ?? null;
        if (!is_string($type) || !in_array($type, ['annotation', 'collection', 'lien_court'], true)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'cible.type',
                    'message' => "Le type de cible doit être 'annotation', 'collection' ou 'lien_court'.",
                ]],
            ], 422);
        }

        $id = $cible['id'] ?? null;
        if ($id === null || (!is_string($id) && !is_int($id))) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'cible.id',
                    'message' => "L'identifiant de la cible est obligatoire.",
                ]],
            ], 422);
        }
        $idStr = (string) $id;

        $motif = $request->input('motif');
        if (!is_string($motif) || trim($motif) === '' || mb_strlen($motif) > 500) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'motif',
                    'message' => 'Le motif doit comporter entre 1 et 500 caractères.',
                ]],
            ], 422);
        }

        $annotation = null;
        $collection = null;
        $lienCourt = null;

        if ($type === 'annotation') {
            $annotation = Annotation::find($idStr);
            if ($annotation === null || !$annotation->est_publique || $annotation->masque_le !== null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'cible.id',
                        'message' => 'Cette annotation n\'existe pas ou n\'est pas visible.',
                    ]],
                ], 404);
            }
        } elseif ($type === 'collection') {
            $collection = Collection::find($idStr);
            if ($collection === null || !$collection->est_publique || $collection->masque_le !== null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'cible.id',
                        'message' => 'Cette collection n\'existe pas ou n\'est pas visible.',
                    ]],
                ], 404);
            }
        } else {
            // lien_court : id est le slug
            $lienCourt = LienCourt::where('slug', $idStr)->first();
            if ($lienCourt === null || $lienCourt->masque_le !== null) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => 'cible.id',
                        'message' => 'Ce lien court n\'existe pas ou est masqué.',
                    ]],
                ], 404);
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
                return response()->json($this->formaterSignalement($existant), 200);
            }
        }

        $signalement = Signalement::create([
            'annotation_id' => $type === 'annotation' ? $annotation->id : null,
            'collection_id' => $type === 'collection' ? $collection->id : null,
            'lien_court_id' => $type === 'lien_court' ? $lienCourt->id : null,
            'auteur_id' => $user?->id,
            'motif' => $motif,
            'statut' => 'en_attente',
        ]);

        return response()->json($this->formaterSignalement($signalement), 201);
    }

    /**
     * V18 : Lister mes signalements (route GET /app/moi/signalements).
     */
    public function mesSignalements(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->has('lot')) {
            $lotBrut = $request->input('lot');
            if (!is_numeric($lotBrut) || (int) $lotBrut < 1 || (int) $lotBrut != $lotBrut) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'lot',
                        'message' => 'Le numéro du lot doit être supérieur ou égal à 1.',
                    ]],
                ], 422);
            }
        }
        $lot = max(1, (int) $request->input('lot', 1));

        if ($request->has('taille')) {
            $tailleBrut = $request->input('taille');
            if (!is_numeric($tailleBrut) || (int) $tailleBrut < 1 || (int) $tailleBrut > 50 || (int) $tailleBrut != $tailleBrut) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'taille',
                        'message' => 'La taille doit être comprise entre 1 et 50.',
                    ]],
                ], 422);
            }
        }
        $taille = max(1, min(50, (int) $request->input('taille', 20)));

        $query = Signalement::with(['lienCourt'])
            ->where('auteur_id', $user->id)
            ->orderByDesc('created_at');

        $total = $query->count();
        $signalements = $query->skip(($lot - 1) * $taille)->take($taille)->get();

        $elements = $signalements->map(fn (Signalement $s): array => $this->formaterSignalement($s))->values()->all();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formaterSignalement(Signalement $s): array
    {
        if ($s->annotation_id !== null) {
            $cible = ['type' => 'annotation', 'id' => (string) $s->annotation_id];
        } elseif ($s->collection_id !== null) {
            $cible = ['type' => 'collection', 'id' => (string) $s->collection_id];
        } else {
            $cible = ['type' => 'lien_court', 'id' => $s->lienCourt?->slug ?? (string) $s->lien_court_id];
        }

        return [
            'id' => (string) $s->id,
            'cible' => $cible,
            'motif' => $s->motif,
            'statut' => $s->statut,
            'cree_le' => $s->created_at->toIso8601String(),
        ];
    }
}
