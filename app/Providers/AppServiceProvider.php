<?php

namespace App\Providers;

use App\Models\Reglage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        $optionsHttp = [
            'headers' => [
                'ngrok-skip-browser-warning' => '1',
            ],
        ];

        $caBundle = $this->resoudreBundleCertificats();
        if ($caBundle !== null) {
            $optionsHttp['verify'] = $caBundle;
        }

        Http::globalOptions($optionsHttp);

        RateLimiter::for('api', function (Request $request) {
            try {
                $quota = max(1, (int) Reglage::lire('quota_api', '60'));
            } catch (\Throwable) {
                $quota = 60;
            }

            return Limit::perMinute($quota)->by($request->ip())->response(function (Request $request, array $headers) {
                $retryAfter = $headers['Retry-After'] ?? 60;

                return response()->json([
                    'erreurs' => [
                        [
                            'code' => 'ERR_TOO_MANY_REQUESTS',
                            'champ' => null,
                            'message' => "Trop de requêtes, réessayez dans {$retryAfter} secondes.",
                        ],
                    ],
                ], 429, $headers);
            });
        });
    }

    /**
     * Fournit un bundle de certificats racine si PHP (ex. XAMPP sous Windows) n'en a pas de configuré.
     */
    private function resoudreBundleCertificats(): ?string
    {
        $curlCa = (string) ini_get('curl.cainfo');
        $opensslCa = (string) ini_get('openssl.cafile');

        if (($curlCa !== '' && is_file($curlCa)) || ($opensslCa !== '' && is_file($opensslCa))) {
            return null;
        }

        $candidats = [
            'C:\\xampp\\phpMyAdmin\\vendor\\composer\\ca-bundle\\res\\cacert.pem',
            'C:\\xampp\\perl\\vendor\\lib\\Mozilla\\CA\\cacert.pem',
        ];

        foreach ($candidats as $chemin) {
            if (is_file($chemin)) {
                return $chemin;
            }
        }

        return null;
    }
}
