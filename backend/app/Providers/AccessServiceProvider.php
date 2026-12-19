<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AccessServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (array_keys(Permissions::MEMBER + Permissions::STAFF + Permissions::ADMIN) as $key) {
            Gate::define($key, fn (User $user) => isset(Permissions::effective($user)[$key]));
        }
    }
}
