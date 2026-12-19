<?php

namespace App\Filament\Pages;

use App\Services\Access;
use App\Services\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Roles extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.roles';

    public string $name = '';

    public string $description = '';

    public string $reason = '';

    public array $keys = [];

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?array $comparison = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('roles.manage') ?? false;
    }

    public function updated(): void
    {
        $this->comparison = null;
    }

    public function select(?int $id): void
    {
        $this->reset('selected', 'name', 'description', 'reason', 'keys', 'comparison');
        $this->resetValidation();
        if ($id) {
            $role = Access::role($id);
            $this->selected = $id;
            $this->name = $role['name'];
            $this->description = $role['description'];
            $this->keys = $role['keys'];
        }
    }

    public function create(): void
    {
        $id = Access::create(auth()->user(), $this->name, $this->description, $this->reason);
        $this->select($id);
        Notification::make()->title('Role created with no permissions')->success()->send();
    }

    public function preview(): void
    {
        $this->validate(['reason' => 'required|string|max:1000']);
        $this->comparison = Access::previewRole(auth()->user(), $this->selected, $this->name, $this->description, $this->keys);
    }

    public function save(): void
    {
        if (! $this->comparison) {
            throw ValidationException::withMessages(['preview' => 'Preview this role before saving.']);
        }
        Access::edit(auth()->user(), $this->selected, $this->name, $this->description, $this->keys, $this->reason, $this->comparison);
        $this->select(null);
        Notification::make()->title('Role updated')->success()->send();
    }

    public function delete(): void
    {
        Access::delete(auth()->user(), $this->selected, $this->reason);
        $this->select(null);
        Notification::make()->title('Role deleted')->success()->send();
    }

    protected function getViewData(): array
    {
        $rows = DB::table('roles')->orderByDesc('built_in')->orderBy('name')->get();
        $counts = DB::table('user_roles')->groupBy('role_id')->selectRaw('role_id, count(*) as total')->pluck('total', 'role_id');
        $features = DB::table('permissions')->whereIn('key', array_keys(Permissions::STAFF))->orderBy('feature')->orderBy('label')->get()->groupBy('feature');

        return compact('rows','counts','features');
    }
}
