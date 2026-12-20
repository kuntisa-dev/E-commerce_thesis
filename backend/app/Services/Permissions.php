<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Permissions
{
    public const MEMBER = [
        'listings.view' => 'Browse listings', 'favorites.manage' => 'Save favorites', 'profiles.view' => 'View public profiles',
        'listings.create' => 'Create listings', 'listings.update' => 'Update own listings', 'listings.withdraw' => 'Withdraw own listings',
        'donations.request' => 'Request a donation', 'requests.cancel' => 'Cancel a handoff', 'requests.decide' => 'Decide requests as donor',
        'requests.collect' => 'Confirm a handoff as donor', 'messages.read' => 'Read own conversations', 'messages.send' => 'Send messages',
        'reports.create' => 'Report a problem', 'blocks.manage' => 'Manage personal blocks', 'ai.listings.suggest' => 'Suggest a category for your draft',
    ];

    public const ADMIN = [
        'roles.manage' => 'Manage custom roles', 'permissions.manage' => 'Manage permission grants', 'users.assign_roles' => 'Assign roles to other members',
    ];

    public const STAFF = [
        'panel.access' => 'Enter the management system', 'dashboard.view' => 'View the dashboard', 'metrics.view' => 'View pilot metrics',
        'users.view' => 'Look up member accounts', 'users.suspend' => 'Suspend accounts', 'users.reinstate' => 'Reinstate accounts',
        'moderation.view' => 'Inspect listings', 'listings.remove' => 'Remove listings', 'listings.restore' => 'Restore listings',
        'reports.review' => 'Read reports', 'reports.resolve' => 'Decide reports', 'categories.manage' => 'Manage categories',
        'pickup_locations.manage' => 'Manage pickup locations', 'audit.view' => 'Read audit history',
    ];

    public static function install(): void
    {
        foreach (self::MEMBER + self::ADMIN + self::STAFF as $key => $label) {
            $feature = Str::headline(Str::before($key, '.'));
            $description = match (true) {
                isset(self::MEMBER[$key]) => 'Available to active members within ownership and participation rules.',
                isset(self::ADMIN[$key]) => 'Reserved for the built-in Administrator role.',
                $key === 'panel.access' => 'Allows entry. Each module requires an additional permission.',
                $key === 'metrics.view' => 'Requires panel access and dashboard access.',
                default => 'Requires panel access. Record restrictions still apply.',
            };
            DB::table('permissions')->insert(compact('key', 'feature', 'label', 'description'));
        }
        self::define('Member', 'Marketplace access for every verified member.', array_keys(self::MEMBER), true);
        self::define('Administrator', 'All management modules and access settings.', array_keys(self::ADMIN + self::STAFF), true);
    }

    public static function define(string $name, string $description, array $keys, bool $builtIn = false, ?string $icon = null, ?string $color = null): int
    {
        $appearance = array_filter(compact('icon', 'color'), fn ($value) => $value !== null);
        $id = DB::table('roles')->insertGetId(compact('name', 'description') + ['built_in' => $builtIn] + $appearance);
        self::sync($id, $keys);

        return $id;
    }

    public static function sync(int $id, array $keys): void
    {
        DB::table('role_permissions')->where('role_id', $id)->delete();
        $grants = DB::table('permissions')->whereIn('key', $keys)->pluck('id')->map(fn ($key) => ['role_id' => $id, 'permission_id' => $key]);
        DB::table('role_permissions')->insert($grants->all());
    }

    public static function enroll(User $user): void
    {
        $member = DB::table('roles')->where('name', 'Member')->value('id');
        DB::table('user_roles')->insertOrIgnore(['user_id' => $user->id, 'role_id' => $member, 'starts_at' => now()]);
    }

    public static function assignments(?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return DB::table('user_roles')->where('starts_at', '<=', $at)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }

    public static function rolesFor(int $user): array
    {
        return self::assignments()->where('user_id', $user)->pluck('role_id')->all();
    }

    // Read through the assignment tables on every check, even for an existing web session.
    public static function effective(User $user, ?array $roleIds = null, ?array $replacement = null): array
    {
        if (! $user->isActive() || ! User::active()->whereKey($user->id)->exists()) {
            return [];
        }
        $roles = $roleIds ?? self::rolesFor($user->id);

        return self::permissionSources($roles, self::grantsForRoles($roles), $replacement);
    }

    public static function roleChanges(array $replacement): array
    {
        $at = now();
        $members = self::assignments($at)->where('role_id', $replacement['id'])->select('user_id');
        $users = User::whereIn('id', $members)->orderBy('id')->get(['id', 'name', 'verified_at', 'suspended_at', 'demo_role']);
        $assignments = self::assignments($at)->whereIn('user_id', $members)->get(['user_id', 'role_id']);
        $grants = self::grantsForRoles($assignments->pluck('role_id')->unique()->all());
        $assignmentsByUser = $assignments->groupBy('user_id');

        $changes = [];
        foreach ($users as $user) {
            $roles = $assignmentsByUser->get($user->id)?->pluck('role_id')->all() ?? [];
            $userGrants = $grants->only($roles);
            $active = $user->isActive();
            $changes[$user->id] = [
                'name' => $user->name,
                'before' => $active ? self::permissionSources($roles, $userGrants) : [],
                'after' => $active ? self::permissionSources($roles, $userGrants, $replacement) : [],
            ];
        }

        return $changes;
    }

    private static function grantsForRoles(array $roles): Collection
    {
        return DB::table('roles')->join('role_permissions', 'roles.id', '=', 'role_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->whereIn('roles.id', $roles)
            ->get(['roles.id', 'roles.name', 'permissions.key'])->groupBy('id');
    }

    private static function permissionSources(array $roles, Collection $grants, ?array $replacement = null): array
    {
        $sources = [];
        foreach ($grants as $id => $rows) {
            if ($id === ($replacement['id'] ?? null)) {
                continue;
            }
            foreach ($rows as $row) {
                if (isset(self::ADMIN[$row->key]) && $row->name !== 'Administrator') {
                    continue;
                }
                $sources[$row->key][] = $row->name;
            }
        }
        if ($replacement && in_array($replacement['id'], $roles, true)) {
            foreach ($replacement['keys'] as $key) {
                $sources[$key][] = $replacement['name'];
            }
        }
        if (! isset($sources['panel.access'])) {
            $sources = array_intersect_key($sources, self::MEMBER);
        }
        if (! isset($sources['dashboard.view'])) {
            unset($sources['metrics.view']);
        }
        ksort($sources);
        foreach ($sources as &$names) {
            sort($names);
        }

        return $sources;
    }

    public static function snapshot(User $user): array
    {
        return ['id' => $user->id, 'version' => hash('sha256', json_encode(self::effective($user), JSON_THROW_ON_ERROR))];
    }
}
