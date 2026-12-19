<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        // The browser uses the first-party session exclusively.
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);
        require base_path('routes/channels.php');
    }
}
