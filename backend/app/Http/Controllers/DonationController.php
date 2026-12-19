<?php

namespace App\Http\Controllers;

use App\Http\Resources\DonationResource;
use App\Models\DonationRequest;
use App\Models\Listing;
use App\Models\User;
use App\Services\Handoffs;
use App\Support\ResultPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DonationController
{
    public function index(Request $request)
    {
        $member = $request->user();
        Gate::authorize('profiles.view');
        Gate::authorize('listings.view');
        $filters = $request->validate([
            'listing_id' => 'sometimes|integer|min:1',
            'open' => 'sometimes|boolean',
        ]);
        $query = DonationRequest::with(['requester', 'listing' => fn ($listings) => $listings->forViewer($member)])
            ->where(fn ($requests) => $requests->where('requester_id', $member->id)
                ->orWhereIn('listing_id', Listing::where('owner_id', $member->id)->select('id')))
            ->when($filters['listing_id'] ?? null, fn ($requests, $id) => $requests->where('listing_id', $id))
            ->when($filters['open'] ?? false, fn ($requests) => $requests->open())
            ->latest('id');
        $page = ResultPage::from($request, $query, limit: 24);

        return $page->respond(DonationResource::collection($page->items));
    }

    public function store(Request $request, Listing $listing)
    {
        $member = $request->user();
        $donation = Handoffs::request($member, $listing);

        return $this->present($donation, $member)->response()->setStatusCode(201);
    }

    public function update(Request $request, DonationRequest $donation): DonationResource
    {
        $data = $request->validate([
            'action' => 'required|in:approve,decline,cancel,collect,propose,accept',
            'proposal' => 'exclude_unless:action,accept|required|array:location,collection_times,deadline_at',
            'proposal.location' => 'required_if:action,accept|string',
            'proposal.collection_times' => 'required_if:action,accept|string',
            'proposal.deadline_at' => 'required_if:action,accept|string',
            'location' => 'exclude_unless:action,propose|required|string|max:255',
            'collection_times' => 'exclude_unless:action,propose|required|string|max:255',
            'deadline_at' => ['required_if:action,propose', 'date', 'after:now', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(Z|\+00:00)$/D'],
        ]);
        $member = $request->user();

        return $this->present(Handoffs::change($member, $donation, $data), $member);
    }

    private function present(DonationRequest $donation, User $member): DonationResource
    {
        return new DonationResource($donation->load(['requester', 'listing' => fn ($listings) => $listings->forViewer($member)]));
    }
}
