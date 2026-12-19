<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $isOwner = $this->owner_id === $request->user()->id;
        $visible = $this->visibleToMembers();
        $available = $this->isDonation() ? $this->quantity - $this->allocated : (int) ($this->status === 'available');

        return [
            ...$this->only(['id', 'title', 'description', 'category', 'condition', 'location', 'type', 'price', 'currency', 'quantity', 'collection_times', 'status', 'moderation_status', 'created_at']),
            'owner' => $this->owner->marketplaceProfile(includeStudies: $isOwner || $visible),
            'can_appeal' => $isOwner && $this->canAppeal(),
            'available_quantity' => $this->isClosed() ? 0 : $available,
            'instructions' => ($isOwner || ($this->approved && $visible)) ? $this->instructions : null,
            'saved' => (bool) $this->saved,
            'photos' => $visible ? $this->photos->map(fn ($photo) => route('photos.show', $photo)) : [],
        ];
    }
}
