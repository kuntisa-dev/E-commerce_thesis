<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

final class PrivateAccess
{
    public static function disconnect(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        }
        if (config('broadcasting.default') === 'reverb') {
            // An offline WebSocket server must not roll back an account restriction.
            DB::afterCommit(fn () => rescue(fn () => Broadcast::connection()->getPusher()
                ->terminateUserConnections((string) $user->id)));
        }
    }
}
