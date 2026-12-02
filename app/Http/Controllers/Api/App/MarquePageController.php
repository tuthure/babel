<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\LotPaginationRequest;
use App\Http\Requests\MarquePage\StoreMarquePageRequest;
use App\Http\Requests\MarquePage\UpdateMarquePageRequest;
use App\Http\Resources\MarquePageResource;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use Babel\Moteur\Interne\Adresse as AdresseMoteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MarquePageController extends Controller
{
    /**
     * M3, M13 : Lister mes marque-pages (route GET /app/moi/marque-pages).
     */
    public function index(LotPaginationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lot = $request->lot();
        $taille = $request->taille();

        $locale = Bibliotheque::locale();
        $query = $user->marquePages()->with('adresse.bibliotheque');

        if ($request->filled('bibliotheque')) {
            $identifiant = (string) $request->input('bibliotheque');
            $query->whereHas('adresse.bibliotheque', fn ($q) => $q->where('identifiant', $identifiant));
        }

        // Filtre par livre (règle 3 : empreinte_livre)
        if ($request->filled('livre')) {
            $empreinteLivre = hash('sha256', (string) $request->input('livre'));
            $query->whereHas('adresse', fn ($q) => $q->where('empreinte_livre', $empreinteLivre));
        }

        $total = $query->count();
        $elements = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($lot - 1) * $taille)
            ->take($taille)
            ->get()
            ->map(fn (MarquePage $mp): MarquePageResource => new MarquePageResource($mp, $locale))
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * M2, M13 : Garder une page en marque-page (route POST /app/moi/marque-pages).
     */
    public function store(StoreMarquePageRequest $request): JsonResponse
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

        $adresseModel = Adresse::trouverOuCreer($adresseStr, $targetBiblio);

        // Règle 7 : Une page ne se garde qu'une fois par membre
        $existe = MarquePage::where('utilisateur_id', $user->id)
            ->where('adresse_id', $adresseModel->id)
            ->exists();

        if ($existe) {
            return $this->erreur('ERR_ALREADY_EXISTS', 'adresse', 'Cette page est déjà dans vos marque-pages.', 409);
        }

        $mp = MarquePage::create([
            'utilisateur_id' => $user->id,
            'adresse_id' => $adresseModel->id,
            'titre' => $request->validated('titre'),
        ]);
        $mp->load('adresse.bibliotheque');

        return (new MarquePageResource($mp, $locale))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * M3 : Renommer un marque-page (route PATCH /app/moi/marque-pages/{id}).
     */
    public function update(UpdateMarquePageRequest $request, string $id): MarquePageResource|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $mp = MarquePage::with('adresse.bibliotheque')->find($id);
        if ($mp === null || $user->cannot('update', $mp)) {
            return $this->introuvable();
        }

        $mp->update(['titre' => $request->validated('titre')]);

        return new MarquePageResource($mp, Bibliotheque::locale());
    }

    /**
     * M3 : Retirer un marque-page (route DELETE /app/moi/marque-pages/{id}).
     */
    public function destroy(Request $request, string $id): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $mp = MarquePage::find($id);
        if ($mp === null || $user->cannot('delete', $mp)) {
            return $this->introuvable();
        }

        $mp->delete();

        return response()->noContent();
    }
}
