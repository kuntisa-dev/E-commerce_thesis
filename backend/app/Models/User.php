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

    protected $casts = ['study_year' => 'integer', 'suspended_at' => 'datetime', 'verified_at' => 'datetime'];

    protected static function booted(): void
    {
        static::created(fn (User $user) => Permissions::enroll($user));
    }

    /** Accept normalized fields from the trusted membership process, never a listing form. */
    public function syncVerifiedStudies(?string $major, ?int $studyYear): void
    {
        $student = $this->role === 'student' && $this->verified_at;
        $major = trim($major ?? '');
        $this->update([
            'major' => $student && $major !== '' && mb_strlen($major) <= 255 ? $major : null,
            'study_year' => $student && $studyYear > 0 && $studyYear <= 32767 ? $studyYear : null,
        ]);
    }

    /** Expose study details only in the marketplace listing and the member's own session. */
    public function marketplaceProfile(bool $includeStudies): array
    {
        $student = $includeStudies && $this->role === 'student' && $this->isActive();

        return [
            ...$this->only('id', 'name', 'role', 'department'),
            'major' => $student ? $this->major : null,
            'study_year' => $student ? $this->study_year : null,
        ];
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
