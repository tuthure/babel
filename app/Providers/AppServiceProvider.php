<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip())->response(function (Request $request, array $headers) {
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
}
