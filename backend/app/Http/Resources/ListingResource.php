<?php

namespace App\Http\Resources;

use App\Services\Contacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $isOwner = $this->owner_id === $request->user()->id;
        $visible = $this->visibleToMembers();
        $browse = $request->routeIs('listings.index');
        $available = $this->isDonation() ? $this->quantity - $this->allocated : (int) ($this->status === 'available');

        return [
            'study_area' => $this->study_area,
            'study_areas' => $this->study_areas,
            'target_year' => $this->target_year,
            'study_area_manual' => $this->when($isOwner, (bool) $this->study_area_manual),
            ...$this->only(['id', 'title', 'description', 'category', 'condition', 'location', 'type', 'price', 'currency', 'quantity', 'collection_times', 'status', 'moderation_status', 'created_at']),
            'owner' => $this->owner->marketplaceProfile(includeStudies: $isOwner || $visible),
            'blocked_by_me' => $this->when(! $isOwner && $request->routeIs('listings.show'),
                fn () => Contacts::blocks($request->user()->id, [$this->owner_id])[$this->owner_id] ?? false),
            'can_appeal' => $isOwner && $this->canAppeal(),
            'available_quantity' => $this->isClosed() ? 0 : $available,
            'instructions' => ($isOwner || ($this->approved && $visible)) ? $this->instructions : null,
            'saved' => (bool) $this->saved,
            'photos' => $visible ? $this->photos->map(fn ($photo) => route('photos.show',
                $browse && $photo->preview_path ? ['photo' => $photo, 'preview' => 1] : $photo)) : [],
        ];
    }
}
