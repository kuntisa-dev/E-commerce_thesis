<?php

namespace App\Filament\Pages;

use App\Models\Listing;
use App\Models\ModerationAction;
use App\Models\Report;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class Moderation extends Dashboard
{
    use WithPagination;

    protected static ?string $title = 'Moderation';

    protected string $view = 'filament.pages.moderation';

    public string $tab = 'reports';

    public string $search = '';

    public static function canAccess(): bool
    {
        return Filament::auth()->user()?->canAccessPanel(Filament::getCurrentOrDefaultPanel()) ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('marketplace')->label('Back to marketplace')->color('gray')->url(config('app.frontend_url')),
        ];
    }

    public function updatedTab(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        $pattern = '%'.trim($this->search).'%';
        $rows = match ($this->tab) {
            'reports' => Report::with(['reporter', 'user', 'listing.owner', 'listing.photos'])->orderByRaw('reviewed_at IS NULL DESC'),
            'listings' => Listing::with(['owner', 'photos'])->whereLike('title', $pattern),
            'members' => User::whereLike('name', $pattern),
            'history' => ModerationAction::with(['admin', 'listing', 'user']),
            default => abort(404),
        };

        return ['rows' => $rows->latest('id')->paginate(12), 'pending' => Report::whereNull('reviewed_at')->count()];
    }

    public function review(int $id): void
    {
        $this->record('review', function () use ($id) {
            $report = Report::lockForUpdate()->findOrFail($id);
            abort_if($report->reviewed_at, 409);
            $report->update(['reviewed_at' => now()]);

            return ['report_id' => $id];
        });
    }

    public function removeListing(int $id): void
    {
        $this->record('remove', function () use ($id) {
            $listing = Listing::lockForUpdate()->findOrFail($id);
            abort_if($listing->status === 'removed', 409);
            $listing->close('removed');

            return ['listing_id' => $id];
        });
    }

    public function suspend(int $id): void
    {
        $this->setSuspension($id, true);
    }

    public function restore(int $id): void
    {
        $this->setSuspension($id, false);
    }

    private function setSuspension(int $id, bool $suspend): void
    {
        $this->record($suspend ? 'suspend' : 'restore', function () use ($id, $suspend) {
            $member = User::lockForUpdate()->findOrFail($id);
            abort_if($member->is_admin, 403);
            abort_if((bool) $member->suspended_at === $suspend, 409);
            $member->update(['suspended_at' => $suspend ? now() : null]);
            if ($suspend && config('session.driver') === 'database') {
                DB::table('sessions')->where('user_id', $id)->delete();
            }

            return ['user_id' => $id];
        });
    }

    private function record(string $action, callable $apply): void
    {
        abort_unless(self::canAccess(), 403);
        DB::transaction(function () use ($action, $apply) {
            $target = $apply();
            ModerationAction::create([...$target, 'action' => $action, 'admin_id' => Filament::auth()->id()]);
        });
        Notification::make()->title('Change saved to moderation history')->success()->send();
    }
}
