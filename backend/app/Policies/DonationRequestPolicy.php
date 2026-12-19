<?php

namespace App\Policies;

use App\Models\DonationRequest;
use App\Models\User;

class DonationRequestPolicy
{
    public function change(User $member, DonationRequest $request, string $action): bool
    {
        $donor = $member->id === $request->listing->owner_id;
        $recipient = $member->id === $request->requester_id;

        return match ($action) {
            'approve','decline','propose' => $donor && $member->can('requests.decide'),
            'collect' => $donor && $member->can('requests.collect'),
            'accept' => $recipient && $member->can('donations.request'),
            'cancel' => ($recipient || ($donor && in_array($request->status, ['approved', 'paused']))) && $member->can('requests.cancel'),
            default => false,
        };
    }
}
