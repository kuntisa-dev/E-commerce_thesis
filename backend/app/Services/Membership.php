<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class Membership
{
    public static function suspend(User $actor, User $member, bool $suspend, string $reason): void
    {
        DB::transaction(function () use ($actor, $member, $suspend, $reason) {
            Access::lock();
            $action = $suspend ? 'users.suspend' : 'users.reinstate';
            Gate::forUser($actor)->authorize($action);
            $member = User::lockForUpdate()->findOrFail($member->id);
            if ($member->is($actor) || (bool) $member->suspended_at === $suspend) {
                throw ValidationException::withMessages(['member' => 'Choose another account and check its current status.']);
            }
            if ($suspend) {
                Access::protectAdministrator($member->id);
            }
            $member->update(['suspended_at' => $suspend ? now() : null]);
            if ($suspend) {
                Handoffs::pauseMember($member->id);
                PrivateAccess::disconnect($member);
            }
            Audit::record($actor, $action, "User #$member->id", ['suspended' => ! $suspend], ['suspended' => $suspend], $reason);
        });
    }

    // Called only by the trusted membership process. Verification never clears suspension.
    public static function eligibility(User $member, bool $eligible, string $reason): void
    {
        DB::transaction(function () use ($member, $eligible, $reason) {
            Access::lock();
            $member = User::lockForUpdate()->findOrFail($member->id);
            if ((bool) $member->verified_at === $eligible) {
                return;
            }
            $member->update(['verified_at' => $eligible ? now() : null]);
            if (! $eligible) {
                $grants = DB::table('user_roles')->join('roles', 'roles.id', '=', 'role_id')->where('user_id', $member->id)
                    ->where('name', '!=', 'Member')->get(['role_id', 'name', 'granted_by', 'starts_at', 'ends_at']);
                foreach ($grants as $grant) {
                    Audit::record(null, 'users.revoke', "User #$member->id", (array) $grant, [], $reason);
                }
                DB::table('user_roles')->where('user_id', $member->id)->whereIn('role_id', $grants->pluck('role_id'))->delete();
                Handoffs::pauseMember($member->id);
                PrivateAccess::disconnect($member);
            } else {
                Permissions::enroll($member);
            }
            Audit::record(null, $eligible ? 'users.verify' : 'users.depart', "User #$member->id", ['eligible' => ! $eligible], ['eligible' => $eligible], $reason);
        });
    }
}
