<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AssignmentReview
{
    public static function preview(User $actor, User $member, array $changes, string $expiry, string $reason): array
    {
        Gate::forUser($actor)->authorize('users.assign_roles');
        if (! $changes || array_any($changes, fn ($value, $id) => ! is_bool($value) || ! is_int($id) || $id < 1)) {
            throw ValidationException::withMessages(['personChanges' => __('people.choose')]);
        }

        $add = array_keys($changes, true, true);
        $remove = array_keys($changes, false, true);
        $until = self::deadline($expiry);
        if ($until && ! $add) {
            throw ValidationException::withMessages(['personExpiry' => __('people.new_only')]);
        }

        // Reuse the individual assignment rules, then compute the impact of both sets together.
        $grants = $add ? Access::previewAssignments($actor, $member, $add, true, $until)['roles'] : [];
        $revocations = $remove ? Access::previewAssignments($actor, $member, $remove, false)['roles'] : [];
        $member = $member->fresh();
        $active = Permissions::rolesFor($member->id);
        sort($active);
        $before = Permissions::effective($member, $active);
        $after = Permissions::effective($member, array_merge(array_diff($active, $remove), $add));
        $assignments = DB::table('user_roles')->where('user_id', $member->id)->orderBy('role_id')
            ->get(['role_id', 'starts_at', 'ends_at'])->map(fn ($row) => (array) $row)->all();

        // Effective permissions hide grants whose prerequisites are currently missing.
        $roleKeys = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'permission_id')
            ->whereIn('role_id', array_unique([...$active, ...$add, ...$remove]))
            ->orderBy('role_id')->orderBy('permissions.key')->get(['role_id', 'permissions.key'])
            ->groupBy('role_id')->map->pluck('key')->toArray();

        return ['user' => $member->id, 'name' => $member->name] + compact('active', 'assignments', 'grants', 'revocations', 'roleKeys', 'expiry', 'reason', 'before', 'after');
    }

    public static function save(User $actor, User $member, array $changes, string $expiry, string $reason, ?array $review): void
    {
        DB::transaction(function () use ($actor, $member, $changes, $expiry, $reason, $review) {
            Access::lock();
            if (! $review || $review !== self::preview($actor, $member, $changes, $expiry, $reason)) {
                throw ValidationException::withMessages(['preview' => __('people.stale')]);
            }

            if ($review['grants']) {
                Access::change($actor, $member, array_keys($review['grants']), true, $reason, self::deadline($expiry));
            }
            if ($review['revocations']) {
                Access::change($actor, $member, array_keys($review['revocations']), false, $reason);
            }
        });
    }

    private static function deadline(string $expiry): ?Carbon
    {
        if ($expiry === '') {
            return null;
        }

        Validator::make(['personExpiry' => $expiry], ['personExpiry' => 'date_format:Y-m-d\TH:i'], ['personExpiry.date_format' => __('people.date_error')])->validate();

        return Carbon::createFromFormat('Y-m-d\TH:i', $expiry, 'Asia/Phnom_Penh')->utc();
    }
}
