<?php

namespace App\Http\Controllers;

use App\Http\Resources\DonationResource;
use App\Models\DonationRequest;
use App\Models\Listing;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DonationController
{
    public function index(Request $request)
    {
        $member = $request->user();
        $requests = DonationRequest::with(['requester', 'listing' => fn ($listings) => $listings->forViewer($member)])
            ->where('requester_id', $member->id)
            ->orWhereHas('listing', fn ($query) => $query->where('owner_id', $member->id))
            ->latest('id')->get();

        return DonationResource::collection($requests);
    }

    public function store(Request $request, Listing $listing)
    {
        $member = $request->user();
        $donation = DB::transaction(function () use ($member, $listing) {
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_unless($current->isDonation() && $current->owner->isActive() && $current->status === 'available', 422, 'No copies are available.');
            abort_if($current->owner_id === $member->id, 422, 'You cannot request your own donation.');
            abort_if($current->requests()->where('requester_id', $member->id)->where('active', true)->exists(), 422, 'You have already requested this item.');

            $donation = $current->requests()->create(['requester_id' => $member->id]);
            Notice::send($current->owner_id, $current, "$member->name requested a copy of $current->title.");

            return $donation;
        });

        return $this->present($donation, $member)->response()->setStatusCode(201);
    }

    public function update(Request $request, DonationRequest $donation): DonationResource
    {
        $action = $request->validate(['action' => 'required|in:approve,decline,cancel,collect'])['action'];
        $member = $request->user();

        $updated = DB::transaction(function () use ($donation, $member, $action) {
            // All stock changes serialize on the listing, then lock a request.
            $listing = Listing::lockForUpdate()->findOrFail($donation->listing_id);
            $current = DonationRequest::lockForUpdate()->findOrFail($donation->id);
            $isDonor = $member->id === $listing->owner_id;
            $isRequester = $member->id === $current->requester_id;
            $authorized = $action === 'cancel'
                ? $isRequester || ($isDonor && $current->status === 'approved')
                : $isDonor;
            abort_unless($authorized, 403);
            abort_if($listing->isClosed(), 422, 'The donation is closed.');

            [$from,$to] = match ($action) {
                'approve' => [['pending'], 'approved'],
                'decline' => [['pending'], 'declined'],
                'cancel' => [['pending', 'approved'], 'cancelled'],
                'collect' => [['approved'], 'collected'],
            };
            abort_unless(in_array($current->status, $from), 422, 'The request has already changed.');
            if ($action === 'approve') {
                abort_unless($current->requester->isActive(), 422, 'This requester is no longer active.');
                abort_if($listing->requests()->allocated()->count() >= $listing->quantity, 422, 'No copies are available.');
            }

            $current->update(['status' => $to]);
            $listing->reconcileStock();
            $recipient = $isDonor ? $current->requester_id : $listing->owner_id;
            Notice::send($recipient, $listing, "Request for $listing->title was $to.");

            return $current;
        });

        return $this->present($updated, $member);
    }

    private function present(DonationRequest $donation, User $member): DonationResource
    {
        return new DonationResource($donation->load(['requester', 'listing' => fn ($listings) => $listings->forViewer($member)]));
    }
}
