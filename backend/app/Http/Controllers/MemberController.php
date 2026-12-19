<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Notice;
use App\Services\Moderation;
use App\Support\ResultPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MemberController
{
    public function notifications(Request $request)
    {
        Gate::authorize('profiles.view');

        $query = Notice::where('user_id', $request->user()->id)->latest('id');
        $page = ResultPage::from($request, $query, limit: 24);

        return $page->respond($page->items);
    }

    public function read(Request $request)
    {
        Gate::authorize('profiles.view');
        Notice::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function report(Request $request)
    {
        Gate::authorize('reports.create');
        $data = $request->validate([
            'target_type' => 'required|in:listing,user',
            'target_id' => 'required|integer|exists:'.($request->target_type === 'listing' ? 'listings' : 'users').',id',
            'reason' => 'required|string|max:2000',
            'details' => 'nullable|string|max:4000',
        ]);

        $report = Moderation::file($request->user(), $data);

        return response()->json(['id' => $report->id], 201);
    }

    public function appeal(Request $request, Listing $listing)
    {
        Gate::authorize('appeal', $listing);
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        $review = Moderation::appeal($request->user(), $listing, $data['reason']);

        return response()->json(['id' => $review->id], 201);
    }
}
