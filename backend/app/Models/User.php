<?php

namespace App\Models;

use App\Services\Permissions;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements FilamentUser
{
    protected $guarded = ['id'];

    protected $visible = ['id', 'name', 'role', 'department'];

    protected $casts = ['suspended_at' => 'datetime', 'verified_at' => 'datetime'];

    protected static function booted(): void
    {
        static::created(fn (User $user) => Permissions::enroll($user));
    }

    public function isAdministrator(): bool
    {
        return $this->can('roles.manage');
    }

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
        return $panel->getId() === 'admin' && $this->can('panel.access');
    }
}
