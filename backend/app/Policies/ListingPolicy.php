<?php

namespace App\Policies;

use App\Models\Listing;
use App\Models\User;

class ListingPolicy
{
    public function view(User $member, Listing $listing): bool
    {
        return $member->can('listings.view') && ($member->id === $listing->owner_id || $listing->visibleToMembers());
    }

    public function update(User $member, Listing $listing): bool
    {
        return $member->id === $listing->owner_id && $member->can('listings.update');
    }

    public function withdraw(User $member, Listing $listing): bool
    {
        return $member->id === $listing->owner_id && $member->can('listings.withdraw');
    }

    public function appeal(User $member, Listing $listing): bool
    {
        return $member->id === $listing->owner_id && $member->can('reports.create');
    }
}
