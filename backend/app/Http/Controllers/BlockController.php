<?php

namespace App\Http\Controllers;

use App\Events\Activity;
use App\Models\User;
use App\Services\Contacts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BlockController
{
    public function __invoke(Request $request, User $user)
    {
        $me = $request->user()->id;
        abort_if($me === $user->id, 422, 'You cannot block your own account.');
        DB::transaction(function () use ($me, $user, $request) {
            Contacts::lock($me, $user->id);
            $pair = ['blocker_id' => $me, 'blocked_id' => $user->id];
            $blocks = DB::table('user_blocks');
            $changed = $request->isMethod('PUT')
                ? $blocks->insertOrIgnore([...$pair, 'created_at' => now()])
                : $blocks->where($pair)->delete();
            if ($changed) {
                event(new Activity($user->id));
                event(new Activity($me));
            }
        });

        return response()->noContent();
    }
}
