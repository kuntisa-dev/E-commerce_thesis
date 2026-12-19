<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        // Campus Wi-Fi can put many unrelated students behind a single address.
        RateLimiter::for('marketplace', function (Request $request) {
            if ($request->is('api/photos/*', 'api/management/*', 'api/broadcasting/auth')) {
                return Limit::none();
            }

            $bucket = $request->isMethodSafe() ? 'reads' : 'writes';

            return Limit::perMinute(max(1, config("marketplace.{$bucket}_per_minute")))
                ->by($bucket.':'.$request->user()->getAuthIdentifier());
        });
        // The browser uses the first-party session exclusively.
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);
        require base_path('routes/channels.php');
    }
}
