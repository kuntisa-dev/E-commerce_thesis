<?php

namespace App\Filament\Pages;

use App\Models\Listing;
use App\Models\Report;
use App\Models\ReviewRequest;
use App\Services\Moderation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\WithPagination;

class Cases extends Page
{
    use WithPagination;

    protected static ?string $title = 'Reports and listings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.cases';

    public string $tab = 'reports';

    public string $search = '';

    public array $reasons = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canAny(['reports.review', 'moderation.view']) ?? false;
    }

    public function mount(): void
    {
        if (! auth()->user()->can('reports.review')) {
            $this->tab = 'listings';
        }
    }

    public function updatedTab(): void
    {
        $this->reset('search', 'reasons');
        $this->resetValidation();
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function decide(string $action, int $id): void
    {
        abort_unless(self::canAccess(), 403);
        $this->validate(["reasons.$id" => 'required|string|max:1000'], [], ["reasons.$id" => 'decision reason']);
        Moderation::decide(auth()->user(), $action, $id, trim($this->reasons[$id]));
        unset($this->reasons[$id]);
        $this->resetValidation();
        Notification::make()->title(match ($action) {
            'resolve' => 'Report resolved',
            'restore' => 'Removal reversed',
            'uphold' => 'Removal upheld',
            default => 'Listing removed',
        })->success()->send();
    }

    protected function getViewData(): array
    {
        $actor = auth()->user();
        $tabs = [];
        if ($actor->can('reports.review')) {
            $tabs = ['reports' => 'Reports', 'appeals' => 'Appeals'];
        }
        if ($actor->can('moderation.view')) {
            $tabs['listings'] = 'Listings';
        }
        abort_unless(isset($tabs[$this->tab]), 403);

        $query = match ($this->tab) {
            'reports' => Report::whereNull('parent_id')->with(['listing.owner', 'listing.photos', 'user', 'repeats', 'assignee', 'decision']),
            'appeals' => ReviewRequest::with(['removal.listing.owner', 'removal.listing.photos', 'removal.report.repeats', 'assignee', 'decision']),
            'listings' => Listing::with(['owner', 'photos'])->whereLike('title', '%'.trim($this->search).'%'),
        };
        if ($this->tab !== 'listings') {
            $query->orderByRaw('reviewed_at IS NULL DESC, escalated_at IS NOT NULL DESC');
        }
        $rows = $query->latest('id')->paginate(12);

        return compact('rows', 'tabs', 'actor');
    }
}
