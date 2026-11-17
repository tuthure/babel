<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AnnotationController extends Controller
{
    /**
     * M6 : Lister mes annotations (route GET /app/moi/annotations).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Validation lot
        if ($request->has('lot')) {
            $lotBrut = $request->input('lot');
            if (!is_numeric($lotBrut) || (int) $lotBrut < 1 || (int) $lotBrut != $lotBrut) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'lot',
                            'message' => 'Le numéro du lot doit être supérieur ou égal à 1.',
                        ],
                    ],
                ], 422);
            }
        }
        $lot = max(1, (int) $request->input('lot', 1));

        // Validation taille
        if ($request->has('taille')) {
            $tailleBrut = $request->input('taille');
            if (!is_numeric($tailleBrut) || (int) $tailleBrut < 1 || (int) $tailleBrut > 50 || (int) $tailleBrut != $tailleBrut) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'taille',
                            'message' => 'La taille doit être comprise entre 1 et 50.',
                        ],
                    ],
                ], 422);
            }
        }
        $taille = max(1, min(50, (int) $request->input('taille', 20)));

        $locale = Bibliotheque::locale();
        $query = $user->annotations()->with(['adresse.bibliotheque', 'utilisateur']);
        $total = $query->count();

        $elements = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get()
            ->map(fn (Annotation $a): array => $this->formatterAnnotation($a, $locale, $user))
            ->values()
            ->all();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * M6 : Annoter une page (route POST /app/moi/annotations).
     */
    public function store(Request $request, Moteur $moteur): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $adresseStr = $request->input('adresse');
        if (!is_string($adresseStr) || $adresseStr === '') {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'adresse',
                        'message' => 'L\'adresse est obligatoire.',
                    ],
                ],
            ], 422);
        }

        // Contrôle de l'adresse par le moteur (F5)
        AdresseMoteur::analyser($adresseStr);

        $contenu = $request->input('contenu');
        if (!is_string($contenu) || trim($contenu) === '' || mb_strlen($contenu) > 2000) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'contenu',
                        'message' => 'Le contenu ne peut pas être vide ni dépasser 2000 caractères.',
                    ],
                ],
            ], 422);
        }

        if (!$request->has('est_publique')) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'est_publique',
                        'message' => 'La visibilité est obligatoire.',
                    ],
                ],
            ], 422);
        }
        $estPublique = (bool) $request->input('est_publique');

        $locale = Bibliotheque::locale();
        $targetIdentifiant = $request->input('bibliotheque');

        if ($targetIdentifiant !== null && $targetIdentifiant !== $locale->identifiant) {
            $targetBiblio = Bibliotheque::where('identifiant', $targetIdentifiant)->first();
            if ($targetBiblio === null) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_UNKNOWN_LIBRARY',
                            'champ' => 'bibliotheque',
                            'message' => 'Cette bibliothèque ne fait pas partie du réseau.',
                        ],
                    ],
                ], 404);
            }
        } else {
            $targetBiblio = $locale;
        }

        $adresseModel = Adresse::trouverOuCreer($adresseStr, $targetBiblio);

        // Si publique et locale, vérifier contre les textes bannis appliqués (Règle 18)
        if ($estPublique && $targetBiblio->id === $locale->id && $adresseModel->texte_banni_id === null) {
            $texte = $moteur->lire($adresseStr);
            $textesAppliques = TexteBanni::where('statut', 'applique')->get();
            foreach ($textesAppliques as $tb) {
                if (str_contains($texte, $tb->texte)) {
                    $adresseModel->update(['texte_banni_id' => $tb->id]);
                    break;
                }
            }
        }

        $annotation = Annotation::create([
            'utilisateur_id' => $user->id,
            'adresse_id' => $adresseModel->id,
            'contenu' => $contenu,
            'est_publique' => $estPublique,
        ]);

        $annotation->load(['adresse.bibliotheque', 'utilisateur']);

        return response()->json($this->formatterAnnotation($annotation, $locale, $user), 201);
    }

    /**
     * M6 : Modifier une annotation (route PATCH /app/moi/annotations/{id}).
     */
    public function update(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Annotation|null $annotation */
        $annotation = Annotation::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->with(['adresse.bibliotheque', 'utilisateur'])
            ->first();

        if ($annotation === null) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => null,
                        'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                    ],
                ],
            ], 404);
        }

        $updates = [];

        if ($request->has('contenu')) {
            $contenu = $request->input('contenu');
            if (!is_string($contenu) || trim($contenu) === '' || mb_strlen($contenu) > 2000) {
                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_INVALID_PARAMETER',
                            'champ' => 'contenu',
                            'message' => 'Le contenu ne peut pas être vide ni dépasser 2000 caractères.',
                        ],
                    ],
                ], 422);
            }
            $updates['contenu'] = $contenu;
        }

        if ($request->has('est_publique')) {
            $updates['est_publique'] = (bool) $request->input('est_publique');
        }

        if ($updates !== []) {
            $annotation->update($updates);
            $annotation->touch();
        }

        $locale = Bibliotheque::locale();

        return response()->json($this->formatterAnnotation($annotation, $locale, $user));
    }

    /**
     * M6 : Supprimer une annotation (route DELETE /app/moi/annotations/{id}).
     */
    public function destroy(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Annotation|null $annotation */
        $annotation = Annotation::where('id', $id)
            ->where('utilisateur_id', $user->id)
            ->first();

        if ($annotation === null) {
            return response()->json([
                'erreurs' => [
                    [
                        'code' => 'ERR_NOT_FOUND',
                        'champ' => null,
                        'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                    ],
                ],
            ], 404);
        }

        // Règle 13 : suppression en cascade des signalements
        $annotation->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatterAnnotation(Annotation $annotation, Bibliotheque $locale, User $user): array
    {
        $estBannie = $annotation->adresse->texte_banni_id !== null;

        return [
            'id' => (string) $annotation->id,
            'bibliotheque' => $annotation->adresse->bibliotheque->identifiant,
            'adresse' => $annotation->adresse->canonique(),
            'contenu' => $annotation->contenu,
            'est_publique' => (bool) $annotation->est_publique,
            'masquee' => (bool) ($annotation->masque_le !== null || $estBannie),
            'a_convertir' => (bool) ($annotation->adresse->bibliotheque_id !== $locale->id),
            'auteur' => [
                'pseudo' => $annotation->utilisateur->pseudo,
            ],
            'est_a_moi' => $annotation->utilisateur_id === $user->id,
            'cree_le' => $annotation->created_at->toIso8601String(),
            'maj_le' => $annotation->updated_at->toIso8601String(),
        ];
    }
}
