<?php

namespace App\Services;

use App\Models\DonationRequest;
use App\Models\Listing;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class Handoffs
{
    public static function request(User $member, Listing $listing): DonationRequest
    {
        Gate::forUser($member)->authorize('donations.request');

        return DB::transaction(function () use ($member, $listing) {
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_unless($current->isDonation() && $current->visibleToMembers() && ! $current->isClosed(), 422, 'This donation is closed.');
            abort_if($current->owner_id === $member->id, 422, 'You cannot request your own donation.');
            self::expireLocked($current);
            abort_if($current->requests()->allocated()->count() >= $current->quantity, 422, 'No copies are available.');
            abort_if($current->requests()->open()->where('requester_id', $member->id)->exists(), 422, 'You have already requested this item.');

            $donation = $current->requests()->make(['requester_id' => $member->id]);
            $donation->transition('pending', 'Copy requested', $member->id);
            Notice::send($current->owner_id, $current, "$member->name requested a copy of $current->title.", action: 'requests');

            return $donation;
        }, 3);
    }

    public static function change(User $member, DonationRequest $request, array $data): DonationRequest
    {
        $action = $data['action'];
        $updated = DB::transaction(function () use ($request, $member, $action, $data) {
            $listing = Listing::lockForUpdate()->findOrFail($request->listing_id);
            $current = $listing->requests()->lockForUpdate()->findOrFail($request->id);
            $current->setRelation('listing', $listing);
            Gate::forUser($member)->authorize('change', [$current, $action]);
            abort_if($listing->isClosed() || ($action !== 'cancel' && ! $listing->visibleToMembers()), 422, 'This donation is closed.');

            // Commit expiry even if this very operation was an attempted late collection.
            if (self::expireLocked($listing) && $current->refresh()->status === 'expired') {
                return null;
            }

            [$from,$to] = match ($action) {
                'approve' => [['pending'], 'approved'],
                'decline' => [['pending'], 'declined'],
                'cancel' => [['pending', 'approved', 'paused'], 'cancelled'],
                'collect' => [['approved'], 'collected'],
                'propose' => [['paused'], 'paused'],
                'accept' => [['paused'], 'approved'],
            };
            abort_unless(in_array($current->status, $from), 422, 'The request has already changed.');
            if ($action === 'approve') {
                abort_if($listing->requests()->allocated()->count() >= $listing->quantity, 422, 'No copies are available.');
            }
            if (! in_array($action, ['cancel', 'decline'])) {
                abort_unless(User::active()->whereIn('id', [$listing->owner_id, $current->requester_id])->sharedLock()->get()->count() === 2, 422, 'This pickup is unavailable.');
            }

            $changes = [];
            $message = "Request $to.";
            if (in_array($action, ['approve', 'propose', 'accept'])) {
                $plan = match ($action) {
                    'approve' => $listing->only('location', 'collection_times') + ['deadline_at' => $data['deadline_at'] ?? now()->addHours(72)],
                    'propose' => array_intersect_key($data, array_flip(['location', 'collection_times', 'deadline_at'])),
                    'accept' => $current->proposal,
                };
                abort_unless($plan, 422, 'There is no proposed pickup.');
                if ($action === 'accept') {
                    // Compare the values the recipient saw under the same lock used to replace proposals.
                    foreach (['location', 'collection_times', 'deadline_at'] as $field) {
                        abort_unless(($data['proposal'][$field] ?? null) === $plan[$field], 422,
                            'The donor changed this proposal. Review the updated pickup first.');
                    }
                }
                $room = DB::table('pickup_locations')->where('name', $plan['location'])->where('active', true)->sharedLock()->first();
                abort_unless($room, 422, 'Choose an available pickup location.');
                $deadline = Carbon::parse($plan['deadline_at'])->utc()->startOfSecond();
                abort_unless($deadline->isFuture(), 422, 'Choose a future pickup deadline.');
                $plan['deadline_at'] = $deadline->toISOString();
                if ($action === 'propose' && $plan === $current->proposal) {
                    return $current;
                }
                $changes = $action === 'propose'
                    ? ['proposal' => $plan, 'pause_reason' => $current->pause_reason]
                    : $plan + ['approved_at' => $current->approved_at ?? now(), 'pickup_location_id' => $room->id];
                $message = ($action === 'propose' ? 'Proposed pickup' : 'Pickup confirmed').' at '.$plan['location'].', '.$plan['collection_times']
                    .'. Collect by '.$deadline->timezone('Asia/Phnom_Penh')->format('j M Y, H:i').' Cambodia time.';
            }
            $current->transition($to, $action, $member->id, $changes);
            $listing->reconcileStock();
            $current->notifyBoth($listing, $message);

            return $current;
        }, 3);

        abort_unless($updated, 422, 'The pickup deadline has passed.');

        return $updated;
    }

    /** The calling transaction holds a write lock on this listing. */
    public static function expireLocked(Listing $listing): int
    {
        $due = $listing->requests()->where('status', 'approved')->where('deadline_at', '<=', now())->lockForUpdate()->get();
        foreach ($due as $request) {
            $request->transition('expired', 'Pickup deadline passed');
            $request->notifyBoth($listing, 'The pickup deadline passed. The copy is available again.');
        }
        if ($due->isNotEmpty()) {
            $listing->reconcileStock();
        }

        return $due->count();
    }

    public static function expireDue(): int
    {
        $expired = 0;
        $ids = DonationRequest::where('status', 'approved')->where('deadline_at', '<=', now())->distinct()->pluck('listing_id');
        foreach ($ids as $id) {
            $expired += DB::transaction(fn () => self::expireLocked(Listing::lockForUpdate()->findOrFail($id)), 3);
        }

        return $expired;
    }

    /** Room and membership updates already hold a transaction. */
    public static function closeRoom(string $name): void
    {
        $id = DB::table('pickup_locations')->where('name', $name)->value('id');
        self::pauseMatching(fn ($requests) => $requests
            ->where(fn ($q) => $q->where('status', 'approved')->where('pickup_location_id', $id))
            ->orWhere('proposal->location', $name), 'The pickup room closed.');
    }

    public static function pauseMember(int $userId): void
    {
        self::pauseMatching(fn ($requests) => $requests->where('requester_id', $userId)
            ->orWhereHas('listing', fn ($q) => $q->where('owner_id', $userId)), 'A participant is unavailable.');
    }

    private static function pauseMatching(callable $filter, string $reason): void
    {
        $ids = DonationRequest::whereIn('status', ['approved', 'paused'])->where($filter)->distinct()->orderBy('listing_id')->pluck('listing_id');
        foreach ($ids as $id) {
            self::pause(Listing::lockForUpdate()->findOrFail($id), $reason, $filter);
        }
    }

    public static function pause(Listing $listing, string $reason, ?callable $filter = null): void
    {
        self::expireLocked($listing);
        $requests = $listing->requests()->whereIn('status', ['approved', 'paused']);
        if ($filter) {
            $requests->where($filter);
        }
        foreach ($requests->lockForUpdate()->get() as $request) {
            if ($request->status === 'paused' && ! $request->proposal && $request->pause_reason === $reason) {
                continue;
            }
            $request->transition('paused',$reason,null,['pause_reason' => $reason]);
            $request->notifyBoth($listing,"Pickup paused. $reason The copy is still reserved.");
        }
    }
}
