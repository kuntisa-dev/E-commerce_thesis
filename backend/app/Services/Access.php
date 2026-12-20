<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Access
{
    public const ICONS = ['crown', 'shield', 'flag', 'pin', 'users', 'key', 'book', 'star'];

    public const COLORS = ['purple', 'blue', 'orange', 'green', 'gray', 'teal', 'rose'];

    // Serializing access writes here keeps previews, eligibility and last-admin checks consistent.
    public static function lock(): int
    {
        return DB::table('roles')->where('name', 'Administrator')->lockForUpdate()->firstOrFail()->id;
    }

    public static function protectAdministrator(int $userId): void
    {
        $role = self::lock();
        $admins = Permissions::assignments()->where('role_id', $role)->whereIn('user_id', User::active()->select('id'));
        if ((clone $admins)->where('user_id', $userId)->exists() && ! $admins->where('user_id', '!=', $userId)->whereNull('ends_at')->exists()) {
            throw ValidationException::withMessages(['member' => 'Keep at least one active administrator without an end date.']);
        }
    }

    public static function provision(int $userId): bool
    {
        return DB::transaction(function () use ($userId) {
            $role = self::lock();
            if (! User::active()->whereKey($userId)->exists() || Permissions::assignments()->where('role_id', $role)->whereIn('user_id', User::active()->select('id'))->exists()) {
                return false;
            }
            DB::table('user_roles')->updateOrInsert(['user_id' => $userId, 'role_id' => $role], ['starts_at' => now(), 'ends_at' => null, 'granted_by' => null]);
            Audit::record(null, 'users.grant', "User #$userId", [], ['role' => 'Administrator'], 'Administrator provisioned from the deployment console');

            return true;
        });
    }

    public static function create(User $actor, string $name, string $description, string $reason, ?string $icon = null, ?string $color = null): int
    {
        return DB::transaction(function () use ($actor, $name, $description, $reason, $icon, $color) {
            self::lock();
            Gate::forUser($actor)->authorize('roles.manage');
            $data = self::roleData($name, $description, [], $icon ?? 'shield', $color ?? 'blue');
            $id = Permissions::define(...$data);
            Audit::record($actor, 'roles.create', "Role #$id", [], $data, $reason);

            return $id;
        });
    }

    public static function role(int $id): array
    {
        $role = DB::table('roles')->find($id);
        if (! $role || $role->built_in) {
            throw ValidationException::withMessages(['role' => 'Choose a custom role.']);
        }
        $keys = DB::table('role_permissions')->where('role_id', $id)->join('permissions', 'permission_id', '=', 'permissions.id')->orderBy('key')->pluck('key')->all();

        return [
            'id' => $id,
            'name' => $role->name,
            'description' => $role->description,
            'keys' => $keys,
            'icon' => $role->icon,
            'color' => $role->color,
        ];
    }

    private static function roleData(string $name, string $description, array $keys, string $icon, string $color, ?int $id = null): array
    {
        $name = trim($name);
        $description = trim($description);
        $data = Validator::make(compact('name', 'description', 'icon', 'color', 'keys'), [
            'name' => ['required', 'string', 'max:80', Rule::unique('roles')->ignore($id)],
            'description' => 'required|string|max:255',
            'icon' => ['required', Rule::in(self::ICONS)],
            'color' => ['required', Rule::in(self::COLORS)],
            'keys' => 'array',
            'keys.*' => ['string', 'distinct', Rule::in(array_keys(Permissions::STAFF))],
        ])->validate();
        if (DB::table('roles')->whereRaw('lower(name) = lower(?)', [$name])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['name' => 'That role name is already in use.']);
        }
        sort($data['keys']);

        return $data;
    }

    public static function previewRole(User $actor, int $id, string $name, string $description, array $keys, ?string $icon = null, ?string $color = null): array
    {
        Gate::forUser($actor)->authorize('roles.manage');
        Gate::forUser($actor)->authorize('permissions.manage');
        $before = self::role($id);
        $after = ['id' => $id] + self::roleData($name, $description, $keys, $icon ?? $before['icon'], $color ?? $before['color'], $id);
        $changes = Permissions::roleChanges($after);

        return compact('before', 'after', 'changes');
    }

    public static function edit(User $actor, int $id, string $name, string $description, array $keys, string $reason, ?array $preview = null, ?string $icon = null, ?string $color = null): void
    {
        DB::transaction(function () use ($actor, $id, $name, $description, $keys, $reason, $preview, $icon, $color) {
            self::lock();
            $change = self::previewRole($actor, $id, $name, $description, $keys, $icon, $color);
            self::verify($preview, $change);
            $data = $change['after'];
            DB::table('roles')->where('id', $id)->update(Arr::only($data, ['name', 'description', 'icon', 'color']));
            Permissions::sync($id, $data['keys']);
            Audit::record($actor, 'roles.edit', "Role #$id", $change['before'], $data, $reason);
        });
    }

    public static function delete(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason) {
            self::lock();
            Gate::forUser($actor)->authorize('roles.manage');
            $before = self::role($id);
            if (DB::table('user_roles')->where('role_id', $id)->exists()) {
                throw ValidationException::withMessages(['role' => 'Remove every assignment before deleting this role.']);
            }
            DB::table('roles')->where('id', $id)->delete();
            Audit::record($actor, 'roles.delete', "Role #$id", $before, [], $reason);
        });
    }

    public static function describe(User $actor, int $id, string $label, string $description, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $label, $description, $reason) {
            self::lock();
            Gate::forUser($actor)->authorize('permissions.manage');
            $before = (array) DB::table('permissions')->where('id', $id)->firstOrFail();
            $data = Validator::make(compact('label', 'description'), ['label' => 'required|string|max:100', 'description' => 'required|string|max:255'])->validate();
            DB::table('permissions')->where('id', $id)->update($data);
            Audit::record($actor, 'permissions.edit', $before['key'], $before, array_replace($before, $data), $reason);
        });
    }

    public static function previewAssignments(User $actor, User $member, array $roles, bool $grant, ?CarbonInterface $until = null): array
    {
        Gate::forUser($actor)->authorize('users.assign_roles');
        $member = $member->fresh();
        if (! $member || $actor->is($member) || ($grant && ! $member->isActive())) {
            throw ValidationException::withMessages(['member' => 'Grant roles only to another active member.']);
        }
        Validator::make(compact('roles'), ['roles' => 'required|array', 'roles.*' => 'distinct|integer|exists:roles,id'])->validate();
        $names = DB::table('roles')->whereIn('id', $roles)->orderBy('id')->pluck('name', 'id')->all();
        if (in_array('Member', $names, true) || ($until && (! $grant || $until->getTimestamp() <= now()->timestamp))) {
            throw ValidationException::withMessages(['roles' => 'Keep the Member role and use a future end time for new grants.']);
        }
        $current = Permissions::rolesFor($member->id);
        $all = DB::table('user_roles')->where('user_id', $member->id)->pluck('role_id')->all();
        if (($grant && array_intersect($roles, $current)) || (! $grant && array_diff($roles, $all))) {
            throw ValidationException::withMessages(['roles' => 'This selection no longer matches the current assignments.']);
        }
        $after = $grant ? array_merge($current, array_keys($names)) : array_diff($current, $roles);
        $changes = [$member->id => ['name' => $member->name, 'before' => Permissions::effective($member), 'after' => Permissions::effective($member, $after)]];

        return ['roles' => $names, 'grant' => $grant, 'ends_at' => $until?->copy()->utc()->toDateTimeString(), 'changes' => $changes];
    }

    private static function verify(?array $preview, array $actual): void
    {
        if ($preview !== null && $preview !== $actual) {
            throw ValidationException::withMessages(['preview' => 'The proposed access changed. Preview it again before saving.']);
        }
    }

    public static function change(User $actor, User $member, array $roles, bool $grant, string $reason, ?CarbonInterface $until = null, ?array $preview = null): void
    {
        DB::transaction(function () use ($actor, $member, $roles, $grant, $reason, $until, $preview) {
            $admin = self::lock();
            $change = self::previewAssignments($actor, $member, $roles, $grant, $until);
            self::verify($preview, $change);
            foreach ($change['roles'] as $id => $role) {
                if (! $grant && $id === $admin) {
                    self::protectAdministrator($member->id);
                }
                $pair = ['user_id' => $member->id, 'role_id' => $id];
                $before = DB::table('user_roles')->where($pair)->first();
                $values = ['starts_at' => now()->toDateTimeString(), 'ends_at' => $change['ends_at'], 'granted_by' => $actor->id];
                if ($grant) {
                    DB::table('user_roles')->updateOrInsert($pair, $values);
                } else {
                    DB::table('user_roles')->where($pair)->delete();
                }
                Audit::record($actor, $grant ? 'users.grant' : 'users.revoke', "User #$member->id",
                    $before ? ['role' => $role] + (array) $before : [], $grant ? ['role' => $role] + $values : [], $reason);
            }
        });
    }

    public static function assign(User $actor, User $member, int $roleId, string $reason, ?CarbonInterface $until = null): void
    {
        self::change($actor, $member, [$roleId], true, $reason, $until);
    }

    public static function revoke(User $actor, User $member, int $roleId, string $reason): void
    {
        self::change($actor, $member, [$roleId], false, $reason);
    }
}
