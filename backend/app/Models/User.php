<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements FilamentUser
{
    protected $guarded = ['id'];

    protected $visible = ['id', 'name', 'role', 'department', 'is_admin'];

    protected $casts = ['is_admin' => 'boolean', 'suspended_at' => 'datetime', 'verified_at' => 'datetime'];

    public function isActive(): bool
    {
        return $this->verified_at && ! $this->suspended_at
            && (! $this->demo_role || app()->environment('local', 'testing'));
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('verified_at')->whereNull('suspended_at')
            ->unless(app()->environment('local', 'testing'), fn ($query) => $query->whereNull('demo_role'));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isActive() && $this->is_admin;
    }
}
