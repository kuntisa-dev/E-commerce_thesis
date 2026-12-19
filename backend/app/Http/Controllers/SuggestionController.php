<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\CategorySuggestions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

final class SuggestionController
{
    public function __invoke(Request $request, CategorySuggestions $suggestions): array
    {
        abort_unless($suggestions::enabled(), 404);
        $input = $request->validate(['text' => 'required|string|max:300', 'listing_id' => 'nullable|integer']);
        if (isset($input['listing_id'])) {
            $listing = Listing::findOrFail($input['listing_id']);
            Gate::authorize('update', $listing);
            abort_unless(! $listing->isClosed() && $listing->visibleToMembers(), 403);
        } else {
            Gate::authorize('listings.create');
        }

        abort_unless($suggestions::safeInput($input['text']), 422, 'Remove contact details, links and personal identifiers before requesting a suggestion.');
        $key = 'suggestion:'.$request->user()->id;
        abort_if(RateLimiter::tooManyAttempts($key, config('suggestions.per_minute')), 429, 'Try again in a minute or choose a category yourself.');
        RateLimiter::hit($key);
        $result = $suggestions->suggest($input['text']);
        abort_if($result === null, 503, 'Suggestion unavailable. You can still choose a category.');

        return $result;
    }
}
