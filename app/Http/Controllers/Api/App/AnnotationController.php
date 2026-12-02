<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Annotation\StoreAnnotationRequest;
use App\Http\Requests\Annotation\UpdateAnnotationRequest;
use App\Http\Requests\LotPaginationRequest;
use App\Http\Resources\AnnotationResource;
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
    public function index(LotPaginationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lot = $request->lot();
        $taille = $request->taille();

        $locale = Bibliotheque::locale();
        $query = $user->annotations()->with(['adresse.bibliotheque', 'utilisateur']);
        $total = $query->count();

        $elements = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get()
            ->map(fn (Annotation $annotation): AnnotationResource => new AnnotationResource($annotation, $locale, $user))
            ->values();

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
    public function store(StoreAnnotationRequest $request, Moteur $moteur): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $adresseStr = (string) $request->validated('adresse');
        AdresseMoteur::analyser($adresseStr);

        $locale = Bibliotheque::locale();
        $targetBiblio = $this->resoudreBibliothequeCible($request->validated('bibliotheque'), $locale);
        if ($targetBiblio instanceof JsonResponse) {
            return $targetBiblio;
        }

        $estPublique = (bool) $request->validated('est_publique');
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
            'contenu' => (string) $request->validated('contenu'),
            'est_publique' => $estPublique,
        ]);

        $annotation->load(['adresse.bibliotheque', 'utilisateur']);

        return (new AnnotationResource($annotation, $locale, $user))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * M6 : Modifier une annotation (route PATCH /app/moi/annotations/{id}).
     */
    public function update(UpdateAnnotationRequest $request, string $id): AnnotationResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $annotation = Annotation::with(['adresse.bibliotheque', 'utilisateur'])->find($id);
        if ($annotation === null || $user->cannot('update', $annotation)) {
            return $this->introuvable();
        }

        $updates = [];
        if ($request->has('contenu')) {
            $updates['contenu'] = (string) $request->validated('contenu');
        }
        if ($request->has('est_publique')) {
            $updates['est_publique'] = (bool) $request->validated('est_publique');
        }

        if ($updates !== []) {
            $annotation->update($updates);
            $annotation->touch();
        }

        return new AnnotationResource($annotation, Bibliotheque::locale(), $user);
    }

    /**
     * M6 : Supprimer une annotation (route DELETE /app/moi/annotations/{id}).
     */
    public function destroy(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $annotation = Annotation::find($id);
        if ($annotation === null || $user->cannot('delete', $annotation)) {
            return $this->introuvable();
        }

        // Règle 13 : suppression en cascade des signalements
        $annotation->delete();

        return response()->noContent();
    }
}
