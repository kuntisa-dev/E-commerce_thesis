<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $canCollect = $this->owner_id === $request->user()->id || $this->approved;
        $available = $this->isDonation() ? $this->quantity - $this->allocated : (int) ($this->status === 'available');

        return [
            ...$this->only(['id', 'title', 'description', 'category', 'condition', 'location', 'type', 'price', 'currency', 'quantity', 'collection_times', 'status', 'moderation_status', 'created_at']),
            'owner' => $this->owner,
            'can_appeal' => $this->owner_id === $request->user()->id && $this->canAppeal(),
            'available_quantity' => $this->isClosed() ? 0 : $available,
            'instructions' => ($canCollect && ($this->visibleToMembers() || $this->owner_id === $request->user()->id)) ? $this->instructions : null,
            'saved' => (bool) $this->saved,
            'photos' => $this->visibleToMembers() ? $this->photos->map(fn ($photo) => route('photos.show', $photo)) : [],
        ];
    }
}
