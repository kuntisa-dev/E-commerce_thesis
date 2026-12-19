<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DonationResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $reschedule = $this->canReschedule();
        $proposal = $this->proposal;

        return [
            ...$this->only(['id', 'status', 'created_at', 'location', 'collection_times', 'deadline_at', 'pause_reason']),
            'proposal' => $proposal,
            'can_propose' => $reschedule && $request->user()->can('change', [$this->resource, 'propose']),
            'can_accept' => $reschedule && $proposal && now()->lt($proposal['deadline_at'])
                && $request->user()->can('change', [$this->resource, 'accept']),
            'requester' => $this->requester,
            'listing' => new ListingResource($this->listing),
        ];
    }
}
