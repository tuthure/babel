<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Collection\AjouterPageCollectionRequest;
use App\Http\Requests\Collection\OrdonnerPagesCollectionRequest;
use App\Http\Requests\Collection\StoreCollectionRequest;
use App\Http\Requests\Collection\UpdateCollectionRequest;
use App\Http\Requests\LotPaginationRequest;
use App\Http\Resources\CollectionResource;
use App\Http\Resources\CollectionResumeResource;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class CollectionAppController extends Controller
{
    /**
     * M4 : Lister mes collections (route GET /app/moi/collections).
     */
    public function index(LotPaginationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lot = $request->lot();
        $taille = $request->taille();

        $query = $user->collections()->withCount('pages');
        $total = $query->count();

        $collections = $query->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => CollectionResumeResource::collection($collections),
        ]);
    }

    /**
     * M4 : Créer une collection (route POST /app/moi/collections).
     */
    public function store(StoreCollectionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::create([
            'utilisateur_id' => $user->id,
            'nom' => (string) $request->validated('nom'),
            'description' => (string) ($request->validated('description') ?? ''),
            'est_publique' => (bool) $request->validated('est_publique', false),
        ]);

        return (new CollectionResource($collection))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * M4 : Lire une de mes collections (route GET /app/moi/collections/{id}).
     */
    public function show(Request $request, string $id): CollectionResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::find($id);
        if ($collection === null || $collection->utilisateur_id !== $user->id) {
            return $this->introuvable();
        }

        return new CollectionResource($collection);
    }

    /**
     * M4, M5 : Modifier une collection (route PATCH /app/moi/collections/{id}).
     */
    public function update(UpdateCollectionRequest $request, string $id): CollectionResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::find($id);
        if ($collection === null || $user->cannot('update', $collection)) {
            return $this->introuvable();
        }

        $updates = [];
        if ($request->has('nom')) {
            $updates['nom'] = (string) $request->validated('nom');
        }
        if ($request->has('description')) {
            $updates['description'] = (string) ($request->validated('description') ?? '');
        }
        if ($request->has('est_publique')) {
            $updates['est_publique'] = (bool) $request->validated('est_publique');
        }

        if ($updates !== []) {
            $collection->update($updates);
            $collection->touch();
        }

        return new CollectionResource($collection);
    }

    /**
     * M4 : Supprimer une collection (route DELETE /app/moi/collections/{id}).
     */
    public function destroy(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::find($id);
        if ($collection === null || $user->cannot('delete', $collection)) {
            return $this->introuvable();
        }

        $collection->delete();

        return response()->noContent();
    }

    /**
     * M4, M13 : Ranger une page dans une collection (route POST /app/moi/collections/{id}/pages).
     */
    public function ajouterPage(AjouterPageCollectionRequest $request, string $id, Moteur $moteur): CollectionResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::find($id);
        if ($collection === null || $user->cannot('update', $collection)) {
            return $this->introuvable();
        }

        $adresseStr = (string) $request->validated('adresse');
        AdresseMoteur::analyser($adresseStr);

        $locale = Bibliotheque::locale();
        $targetBiblio = $this->resoudreBibliothequeCible($request->validated('bibliotheque'), $locale);
        if ($targetBiblio instanceof JsonResponse) {
            return $targetBiblio;
        }

        $adresseModel = Adresse::trouverOuCreer($adresseStr, $targetBiblio);

        // Si la collection est publique, vérifier si la page contient un texte banni
        if ($collection->est_publique && $targetBiblio->id === $locale->id && $adresseModel->texte_banni_id === null) {
            $texte = $moteur->lire($adresseStr);
            $textesAppliques = TexteBanni::where('statut', 'applique')->get();
            foreach ($textesAppliques as $tb) {
                if (str_contains($texte, $tb->texte)) {
                    $adresseModel->update(['texte_banni_id' => $tb->id]);
                    break;
                }
            }
        }

        $nbPages = $collection->pages()->count();

        if ($request->has('position')) {
            $position = (int) $request->validated('position');
            if ($position > $nbPages + 1) {
                return $this->erreur(
                    'ERR_INVALID_PARAMETER',
                    'position',
                    'La position doit être comprise entre 1 et '.($nbPages + 1).'.',
                );
            }

            // Décaler les pages suivantes en ordre décroissant pour éviter les collisions UNIQUE
            $pagesADecaler = CollectionPage::where('collection_id', $collection->id)
                ->where('position', '>=', $position)
                ->orderByDesc('position')
                ->get();

            foreach ($pagesADecaler as $p) {
                CollectionPage::where('collection_id', $collection->id)
                    ->where('position', $p->position)
                    ->update(['position' => $p->position + 1]);
            }
        } else {
            $position = $nbPages + 1;
        }

        CollectionPage::create([
            'collection_id' => $collection->id,
            'position' => $position,
            'adresse_id' => $adresseModel->id,
        ]);

        $collection->touch();

        return new CollectionResource($collection);
    }

    /**
     * M4 : Réordonner les pages d'une collection (route PUT /app/moi/collections/{id}/pages).
     */
    public function ordonnerPages(OrdonnerPagesCollectionRequest $request, string $id): CollectionResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::find($id);
        if ($collection === null || $user->cannot('update', $collection)) {
            return $this->introuvable();
        }

        /** @var array<int, array{adresse: string, bibliotheque?: ?string}> $pagesInput */
        $pagesInput = $request->validated('pages');

        foreach ($pagesInput as $p) {
            AdresseMoteur::analyser($p['adresse']);
        }

        $locale = Bibliotheque::locale();

        DB::transaction(function () use ($collection, $pagesInput, $locale): void {
            CollectionPage::where('collection_id', $collection->id)->delete();

            $pos = 1;
            foreach ($pagesInput as $p) {
                $targetIdentifiant = $p['bibliotheque'] ?? null;
                $targetBiblio = ($targetIdentifiant !== null && $targetIdentifiant !== $locale->identifiant)
                    ? Bibliotheque::where('identifiant', $targetIdentifiant)->first() ?? $locale
                    : $locale;

                $adresseModel = Adresse::trouverOuCreer($p['adresse'], $targetBiblio);

                CollectionPage::create([
                    'collection_id' => $collection->id,
                    'position' => $pos++,
                    'adresse_id' => $adresseModel->id,
                ]);
            }
        });

        $collection->touch();

        return new CollectionResource($collection);
    }

    /**
     * M4 : Retirer une page d'une collection (route DELETE /app/moi/collections/{id}/pages/{position}).
     */
    public function retirerPage(Request $request, string $id, string $position): CollectionResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = Collection::find($id);
        if ($collection === null || $user->cannot('update', $collection)) {
            return $this->introuvable();
        }

        if (! is_numeric($position) || (int) $position < 1) {
            return $this->introuvable('position', 'Position introuvable.');
        }

        $posInt = (int) $position;

        $page = CollectionPage::where('collection_id', $collection->id)
            ->where('position', $posInt)
            ->first();

        if ($page === null) {
            return $this->introuvable();
        }

        CollectionPage::where('collection_id', $collection->id)
            ->where('position', $posInt)
            ->delete();

        $pagesADecaler = CollectionPage::where('collection_id', $collection->id)
            ->where('position', '>', $posInt)
            ->orderBy('position', 'asc')
            ->get();

        foreach ($pagesADecaler as $p) {
            CollectionPage::where('collection_id', $collection->id)
                ->where('position', $p->position)
                ->update(['position' => $p->position - 1]);
        }

        $collection->touch();

        return new CollectionResource($collection);
    }
}
