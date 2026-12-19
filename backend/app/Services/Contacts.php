<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Contacts
{
    /** Serialize sends and block changes in the same order, including a first message. */
    public static function lock(int $first, int $second): void
    {
        User::whereKey([$first, $second])->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** @return array<int,bool> Other member ID => whether I have blocked them. */
    public static function blocks(int $memberId): array
    {
        $rows = DB::table('user_blocks')->where('blocker_id', $memberId)->orWhere('blocked_id', $memberId)->get();
        $blocked = [];
        foreach ($rows as $row) {
            if ($row->blocker_id === $memberId) {
                $blocked[$row->blocked_id] = true;
            } else {
                $blocked[$row->blocker_id] ??= false;
            }
        }

        return $blocked;
    }
}
