<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class Settings
{
    public static function save(User $actor, string $table, ?int $id, string $name, string $instructions, bool $active, string $reason): void
    {
        abort_unless(in_array($table, ['categories', 'pickup_locations'], true), 404);
        DB::transaction(function () use ($actor, $table, $id, $name, $instructions, $active, $reason) {
            Gate::forUser($actor)->authorize("$table.manage");
            $old = $id ? DB::table($table)->lockForUpdate()->where('id', $id)->firstOrFail() : null;
            $name = trim($name);
            $data = Validator::make(compact('name', 'instructions', 'active'), [
                'name' => ['required', 'string', 'max:100', Rule::unique($table)->ignore($id)],
                'instructions' => 'nullable|string|max:1000', 'active' => 'boolean',
            ])->validate();
            if ($table === 'pickup_locations' && $old?->active && ! $active) {
                Handoffs::closeRoom($old->name);
            }
            if ($old) {
                DB::table($table)->where('id', $id)->update($data);
            } else {
                $id = DB::table($table)->insertGetId($data);
            }
            Audit::record($actor, $table.($old ? '.edit' : '.create'), "$table #$id", (array) $old, ['id' => $id] + $data, $reason);
        });
    }
}
