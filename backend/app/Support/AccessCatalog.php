<?php

namespace App\Support;

use App\Services\Permissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AccessCatalog
{
    /** Present the registered actions by task. This mapping never grants access. */
    private const GROUPS = [
        'office' => ['building-office-2', 'panel.access'],
        'dashboard' => ['squares-2x2', 'dashboard.view', 'metrics.view'],
        'users' => ['users', 'users.view', 'users.suspend', 'users.reinstate', 'profiles.view', 'blocks.manage'],
        'listings' => ['tag', 'moderation.view', 'listings.remove', 'listings.restore', 'listings.view', 'favorites.manage', 'listings.create', 'listings.update', 'listings.withdraw', 'ai.listings.suggest'],
        'donations' => ['gift', 'donations.request', 'requests.cancel', 'requests.decide', 'requests.collect'],
        'reports' => ['flag', 'reports.review', 'reports.resolve', 'reports.create'],
        'categories' => ['squares-plus', 'categories.manage'],
        'locations' => ['map-pin', 'pickup_locations.manage'],
        'roles' => ['shield-check', 'roles.manage', 'permissions.manage', 'users.assign_roles'],
        'audit' => ['clipboard-document-list', 'audit.view'],
        'settings' => ['cog-6-tooth'],
        'messages' => ['chat-bubble-left-right', 'messages.read', 'messages.send'],
    ];

    public static function roleName(string $name): string
    {
        return match ($name) {
            'Member' => __('access.member'),
            'Administrator' => __('access.administrator'),
            __('access.member'), __('access.administrator') => $name.' · '.__('access.custom'),
            default => $name,
        };
    }

    public static function roles(): Collection
    {
        $counts = Permissions::assignments()->groupBy('role_id')->selectRaw('role_id, count(*) as total');

        return DB::table('roles')->leftJoinSub($counts, 'assigned', 'assigned.role_id', '=', 'roles.id')
            ->selectRaw('roles.*, coalesce(assigned.total, 0) as members')
            ->orderByRaw("case when built_in and name = 'Administrator' then 0 when built_in then 2 else 1 end")
            ->orderByRaw("case icon when 'shield' then 0 when 'flag' then 1 else 2 end")
            ->orderBy('name')->get()->keyBy('id');
    }

    public static function labels(?Collection $permissions = null): array
    {
        $default = Permissions::STAFF + Permissions::MEMBER + Permissions::ADMIN;
        $translations = __('access.labels');

        return ($permissions ?? DB::table('permissions')->get())->mapWithKeys(function ($row) use ($default, $translations) {
            $label = $row->label === ($default[$row->key] ?? null) ? ($translations[$row->key] ?? $row->label) : $row->label;

            return [$row->key => $label];
        })->all();
    }

    public static function groups(array $labels, bool $includeMember = false, bool $selectableOnly = false): array
    {
        $groups = [];
        foreach (self::GROUPS as $group => $entries) {
            $icon = array_shift($entries);
            $items = [];
            foreach ($entries as $key) {
                if (isset($labels[$key]) && (isset(Permissions::STAFF[$key]) || (! $selectableOnly && ($includeMember || isset(Permissions::ADMIN[$key]))))) {
                    $items[$key] = $labels[$key];
                }
            }
            if ($items || (! $selectableOnly && in_array($group, ['donations', 'settings'], true))) {
                $groups[$group] = ['title' => __("access.groups.$group"), 'icon' => $icon, 'items' => $items];
            }
        }

        return $groups;
    }

    /** Summarize effective changes, including access retained through another active role. */
    public static function impact(array $preview): array
    {
        $grants = array_diff($preview['after']['keys'], $preview['before']['keys']);
        $revocations = array_diff($preview['before']['keys'], $preview['after']['keys']);
        $members = [];
        $gains = $losses = $unchanged = 0;
        foreach ($preview['changes'] as $id => $person) {
            $added = array_keys(array_diff_key($person['after'], $person['before']));
            $removed = array_keys(array_diff_key($person['before'], $person['after']));
            $others = [];
            foreach ([...$grants, ...$revocations] as $key) {
                if (isset($person['before'][$key], $person['after'][$key])) {
                    $others[$key] = array_values(array_diff($person['after'][$key], [$preview['after']['name']]));
                }
            }
            $gains += (int) (bool) $added;
            $losses += (int) (bool) $removed;
            $unchanged += (int) (! $added && ! $removed);
            $members[] = ['id' => $id, 'name' => $person['name']] + compact('added', 'removed', 'others');
        }

        return compact('grants', 'revocations', 'gains', 'losses', 'unchanged', 'members');
    }
}
