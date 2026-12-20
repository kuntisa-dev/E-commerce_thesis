<?php

namespace App\Filament\Pages;

use App\Models\Listing;
use App\Models\Report;
use App\Models\ReviewRequest;
use App\Services\Moderation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\WithPagination;

use function Filament\Support\original_request;

class Cases extends Page
{
    use WithPagination;

    protected static ?string $title = 'Reports and listings';

    protected string $view = 'filament.pages.cases';

    public string $tab = 'reports';

    public string $search = '';

    public array $reasons = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canAny(['reports.review', 'moderation.view']) ?? false;
    }

    public static function canViewTab(string $tab): bool
    {
        $permission = match ($tab) {
            'reports', 'appeals' => 'reports.review',
            'listings', 'donations' => 'moderation.view',
            default => null,
        };

        return $permission !== null && (auth()->user()?->can($permission) ?? false);
    }

    public static function navigationTab(): string
    {
        $tab = self::requestedTab();

        return $tab === 'appeals' ? 'reports' : $tab;
    }

    public function mount(): void
    {
        $this->tab = self::requestedTab();
    }

    private static function requestedTab(): string
    {
        $tab = original_request()->query('tab');
        abort_if($tab !== null && ! is_string($tab), 404);

        return $tab ?? (self::canViewTab('reports') ? 'reports' : 'listings');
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
        if (self::canViewTab('reports')) {
            $tabs = ['reports' => __('office.reports'), 'appeals' => __('office.appeals')];
        }
        if (self::canViewTab('listings')) {
            $tabs['listings'] = __('office.listings');
            $tabs['donations'] = __('office.donations');
        }
        abort_unless(isset($tabs[$this->tab]), 403);

        $listingQueue = in_array($this->tab, ['listings', 'donations'], true);
        $query = match ($this->tab) {
            'reports' => Report::whereNull('parent_id')->with(['listing.owner', 'listing.photos', 'user', 'repeats', 'assignee', 'decision']),
            'appeals' => ReviewRequest::with(['removal.listing.owner', 'removal.listing.photos', 'removal.report.repeats', 'assignee', 'decision']),
            'listings', 'donations' => Listing::with(['owner', 'photos'])
                ->whereLike('title', '%'.trim($this->search).'%')
                ->when($this->tab === 'donations', fn ($listings) => $listings->where('type', 'donation')),
        };
        if (! $listingQueue) {
            $query->orderByRaw('reviewed_at IS NULL DESC, escalated_at IS NOT NULL DESC');
        }
        $rows = $query->latest('id')->paginate(12);

        return compact('rows', 'tabs', 'actor', 'listingQueue');
    }
}
