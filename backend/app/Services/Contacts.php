<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Contacts
{
    /** @return array<int,bool> Online if any session was active within two 30-second session polls. */
    public static function presence(array $contacts): array
    {
        if (! $contacts || config('session.driver') !== 'database') {
            return [];
        }

        $online = DB::connection(config('session.connection'))->table(config('session.table'))
            ->whereIn('user_id', $contacts)
            ->where('last_activity', '>', now()->subMinute()->timestamp)
            ->distinct()->pluck('user_id')->all();

        return array_fill_keys($online, true) + array_fill_keys($contacts, false);
    }

    /** Serialize sends and block changes in the same order, including a first message. */
    public static function lock(int $first, int $second): void
    {
        User::whereKey([$first, $second])->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** @return array<int,bool> Other member ID => whether I have blocked them. */
    public static function blocks(int $memberId, array $contacts): array
    {
        if (! $contacts) {
            return [];
        }
        $rows = DB::table('user_blocks')
            ->where(fn ($outgoing) => $outgoing->where('blocker_id', $memberId)->whereIn('blocked_id', $contacts))
            ->orWhere(fn ($incoming) => $incoming->where('blocked_id', $memberId)->whereIn('blocker_id', $contacts))
            ->get();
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
