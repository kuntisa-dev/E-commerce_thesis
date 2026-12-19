<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class AuditHistory extends Page
{
    use WithPagination;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 50;

    protected static ?string $title = 'Audit history';

    protected string $view = 'filament.pages.audit-history';

    public string $operator = '';

    public string $target = '';

    public string $date = '';

    public string $action = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('audit.view') ?? false;
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('operator', 'action', 'date', 'target');
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        $logs = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->select(['a.*', 'u.name as operator'])->orderByDesc('a.id');
        if ($this->operator !== '') {
            $logs->whereLike('u.name', '%'.trim($this->operator).'%');
        }
        if ($this->target !== '') {
            $logs->whereLike('a.target', '%'.trim($this->target).'%');
        }
        if ($this->action !== '') {
            $logs->where('a.action', $this->action);
        }
        if ($this->date !== '') {
            if (! Carbon::canBeCreatedFromFormat($this->date, 'Y-m-d')) {
                $logs->whereRaw('1=0');
            } else {
                $from = Carbon::createFromFormat('!Y-m-d', $this->date, 'Asia/Phnom_Penh')->utc();
                $logs->where('a.created_at', '>=', $from)->where('a.created_at', '<', $from->copy()->addDay());
            }
        }

        return ['rows' => $logs->paginate(15), 'actions' => DB::table('audit_logs')->distinct()->orderBy('action')->pluck('action')];
    }
}
