<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DonationResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'status', 'created_at']),
            'requester' => $this->requester,
            'listing' => new ListingResource($this->listing),
        ];
    }
}
