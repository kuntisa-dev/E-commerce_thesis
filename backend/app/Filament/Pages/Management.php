<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Permissions;
use Filament\Pages\Dashboard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Management extends Dashboard
{
    protected static ?string $title = 'Management System';

    protected static ?string $navigationLabel = 'Overview';

    protected string $view = 'filament.pages.management';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('panel.access') ?? false;
    }

    protected function getViewData(): array
    {
        $access = Permissions::effective(auth()->user());
        $counts = $rates = [];
        $oldest = null;
        if (isset($access['dashboard.view'])) {
            if (isset($access['users.view'])) {
                $counts['Active members'] = User::active()->count();
            }
            if (isset($access['moderation.view'])) {
                $counts['Sale listings'] = DB::table('listings')->where('type', 'sale')->count();
                $counts['Donation listings'] = DB::table('listings')->where('type', 'donation')->count();
            }
            if (isset($access['reports.review'])) {
                $open = DB::table('reports')->whereNull('reviewed_at')->whereNull('parent_id');
                $counts['Open reports'] = $open->count();
                if ($start = $open->min('created_at')) {
                    $oldest = Carbon::parse($start)->diffForHumans();
                }
            }
            if (isset($access['metrics.view'])) {
                $rates = $this->rates();
            }
        }

        return compact('counts', 'rates', 'oldest');
    }

    private function rates(): array
    {
        $end = now();
        $start = $end->copy()->subWeek();
        $finished = DB::table('donation_requests')->whereNotNull('approved_at')->whereBetween('updated_at', [$start, $end])
            ->whereIn('status', ['collected', 'expired', 'cancelled']);
        $total = $finished->count();
        $collected = $finished->where('status', 'collected')->count();

        // Use timestamps only. A late reply counts once in the denominator.
        $chats = DB::table('conversations as c')->join('listings as l', 'l.id', '=', 'c.listing_id')
            ->where('l.type', 'sale')->whereBetween('c.created_at', [$start, $end->copy()->subDay()])
            ->select(['c.created_at'])->selectSub(DB::table('messages')->selectRaw('min(created_at)')
            ->whereColumn('conversation_id', 'c.id')->whereColumn('sender_id', 'l.owner_id'), 'replied_at');
        $timely = $mature = 0;
        foreach ($chats->cursor() as $chat) {
            $mature++;
            if ($chat->replied_at && Carbon::parse($chat->replied_at)->lte(Carbon::parse($chat->created_at)->addDay())) {
                $timely++;
            }
        }

        return [
            ['Handoffs completed', $collected, $total, 'Approved reservations that ended in collection, cancellation or expiry.'],
            ['Seller replies within 24 hours', $timely, $mature, 'New sale conversations at least 24 hours old.'],
        ];
    }
}
