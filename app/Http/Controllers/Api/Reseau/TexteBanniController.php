<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

final class TexteBanniController extends Controller
{
    /**
     * B5, A6 : Relever les textes bannis appliqués d'origine locale (route GET /textes-bannis).
     */
    public function __invoke(): JsonResponse
    {
        $biblioLocale = Bibliotheque::locale();

        $textes = TexteBanni::query()
            ->where('origine_id', $biblioLocale->id)
            ->where('statut', 'applique')
            ->orderByDesc('decide_le')
            ->get();

        $elements = $textes->map(function (TexteBanni $tb): array {
            $date = $tb->decide_le ?? $tb->created_at;

            return [
                'texte' => $tb->texte,
                'empreinte' => $tb->empreinte,
                'motif' => $tb->motif,
                'banni_le' => $date ? $date->toIso8601String() : now()->toIso8601String(),
            ];
        })->values()->all();

        $response = response()->json([
            'elements' => $elements,
        ]);

        $response->headers = new class($response->headers->all()) extends ResponseHeaderBag
        {
            protected function computeCacheControlValue(): string
            {
                return 'no-store';
            }
        };

        return $response;
    }
}
