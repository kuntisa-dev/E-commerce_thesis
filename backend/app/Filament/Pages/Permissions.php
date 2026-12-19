<?php

namespace App\Filament\Pages;

use App\Services\Access;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class Permissions extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 30;

    protected string $view = 'filament.pages.permissions';

    public string $label = '';

    public string $description = '';

    public string $reason = '';

    #[Locked]
    public ?int $selected = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('permissions.manage') ?? false;
    }

    public function select(?int $id): void
    {
        $this->reset('selected', 'label', 'description', 'reason');
        $this->resetValidation();
        if ($id) {
            $item = DB::table('permissions')->where('id', $id)->firstOrFail();
            $this->selected = $id;
            $this->label = $item->label;
            $this->description = $item->description;
        }
    }

    public function save(): void
    {
        Access::describe(auth()->user(), $this->selected, $this->label, $this->description, $this->reason);
        $this->select(null);
        Notification::make()->title('Permission details updated')->success()->send();
    }

    protected function getViewData(): array
    {
        $features = DB::table('permissions')->orderBy('feature')->orderBy('key')->get()->groupBy('feature');
        $roles = DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_id')->orderBy('name')->get()->groupBy('permission_id');

        return compact('features','roles');
    }
}
