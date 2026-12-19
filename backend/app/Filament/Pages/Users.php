<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Access;
use App\Services\Membership;
use App\Services\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    public string $assignmentReason = '';

    public string $until = '';

    public bool $grant = true;

    public array $roles = [];

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?array $comparison = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('users.view') ?? false;
    }

    public function updated(string $field): void
    {
        $this->comparison = null;
        if (in_array($field, ['search', 'status', 'roleFilter'], true)) {
            $this->resetPage();
            $this->select(null);
        }
        if ($field === 'grant') {
            $this->reset('roles', 'until');
        }
    }

    public function select(?int $id): void
    {
        $this->reset('roles', 'until', 'grant', 'comparison', 'reason', 'assignmentReason');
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

    private function deadline(): ?Carbon
    {
        $this->validate(['until' => 'nullable|date_format:Y-m-d\TH:i', 'assignmentReason' => 'required|string|max:1000']);

        return $this->until ? Carbon::createFromFormat('Y-m-d\TH:i', $this->until, 'Asia/Phnom_Penh')->utc() : null;
    }

    public function preview(): void
    {
        $this->comparison = Access::previewAssignments(auth()->user(), User::findOrFail($this->selected), $this->roles, $this->grant, $this->deadline());
    }

    public function save(): void
    {
        if (! $this->comparison) {
            throw ValidationException::withMessages(['preview' => 'Preview this assignment before saving.']);
        }
        Access::change(auth()->user(), User::findOrFail($this->selected), $this->roles, $this->grant, $this->assignmentReason, $this->deadline(), $this->comparison);
        $this->select($this->selected);
        Notification::make()->title('Assignments updated')->success()->send();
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
        $effective = $assignments = $choices = [];
        if ($member && auth()->user()->can('users.assign_roles')) {
            $effective = Permissions::effective($member);
            $assignments = DB::table('roles')->join('user_roles', 'role_id', '=', 'roles.id')->where('user_id', $member->id)->orderBy('name')->get();
            $choices = DB::table('roles')->where('name', '!=', 'Member')->orderBy('name')
                ->when($this->grant, fn ($q) => $q->whereNotIn('id', Permissions::rolesFor($member->id)), fn ($q) => $q->whereIn('id', $assignments->pluck('id')))->get();
        }

        return compact('rows','member','effective','assignments','choices','filterRoles');
    }
}
