<?php

namespace App\Filament\Pages;

use App\Services\Settings as Directory;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class Settings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.settings';

    public string $name = '';

    public string $instructions = '';

    public string $reason = '';

    public bool $active = true;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public string $directory = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->canAny(['categories.manage', 'pickup_locations.manage']) ?? false;
    }

    public function mount(): void
    {
        $this->open(auth()->user()->can('pickup_locations.manage') ? 'pickup_locations' : 'categories');
    }

    public function open(string $directory): void
    {
        abort_unless(in_array($directory, ['pickup_locations', 'categories'], true), 404);
        Gate::authorize("$directory.manage");
        $this->directory = $directory;
        $this->select(null);
    }

    public function select(?int $id): void
    {
        Gate::authorize("$this->directory.manage");
        $this->reset('name', 'instructions', 'reason', 'active', 'selected');
        $this->resetValidation();
        if ($id) {
            $entry = DB::table($this->directory)->where('id', $id)->firstOrFail();
            $this->selected = $id;
            $this->name = $entry->name;
            $this->instructions = $entry->instructions ?? '';
            $this->active = (bool) $entry->active;
        }
    }

    public function save(): void
    {
        Directory::save(auth()->user(), $this->directory, $this->selected, $this->name, $this->instructions, $this->active, $this->reason);
        $this->select(null);
        Notification::make()->title('Directory updated')->success()->send();
    }

    protected function getViewData(): array
    {
        Gate::authorize("$this->directory.manage");

        return ['rows' => DB::table($this->directory)->orderByDesc('active')->orderBy('name')->get()];
    }
}
