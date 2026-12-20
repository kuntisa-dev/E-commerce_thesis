<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Membership;
use App\Services\Permissions;
use App\Support\AccessCatalog;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class Users extends Page
{
    use WithPagination;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.users';

    public string $search = '';

    public string $status = '';

    public string $roleFilter = '';

    public string $reason = '';

    #[Locked]
    public ?int $selected = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('users.view') ?? false;
    }

    public function updated(string $field): void
    {
        if (in_array($field, ['search', 'status', 'roleFilter'], true)) {
            $this->resetPage();
            $this->select(null);
        }
    }

    public function select(?int $id): void
    {
        $this->reset('reason');
        $this->resetValidation();
        $this->selected = $id;
    }

    public function suspend(bool $suspend): void
    {
        $this->validate(['reason' => 'required|string|max:1000']);
        Membership::suspend(auth()->user(), User::findOrFail($this->selected), $suspend, $this->reason);
        $this->select($this->selected);
        Notification::make()->title($suspend ? 'Member suspended' : 'Suspension lifted')->success()->send();
    }

    protected function getViewData(): array
    {
        $input = trim($this->search);
        $query = User::query()->when($input !== '', fn ($q) => $q->where(fn ($names) => $names->whereLike('name', "%$input%")->orWhere('university_id', $input)));
        match ($this->status) {
            'active' => $query->active(),
            'departed' => $query->whereNull('verified_at'),
            'suspended' => $query->whereNotNull('suspended_at'),
            default => null,
        };
        $filterRoles = [];
        if (auth()->user()->can('users.assign_roles')) {
            $filterRoles = DB::table('roles')->where('name', '!=', 'Member')->orderBy('name')->pluck('name', 'id');
            if ($this->roleFilter !== '') {
                $query->active()->whereIn('id', Permissions::assignments()->where('role_id', (int) $this->roleFilter)->select('user_id'));
            }
        }
        $rows = $query->orderBy('name')->paginate(15);
        $member = $this->selected ? User::findOrFail($this->selected) : null;
        $effective = $assignments = [];
        if ($member && auth()->user()->can('users.assign_roles')) {
            $effective = Permissions::effective($member);
            $assignments = DB::table('roles')->join('user_roles', 'role_id', '=', 'roles.id')->where('user_id', $member->id)->orderBy('name')->get();

        }

        $permissionLabels = $member && $effective ? AccessCatalog::labels() : [];

        return compact('permissionLabels', 'rows', 'member', 'effective', 'assignments', 'filterRoles');
    }
}
