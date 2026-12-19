<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $guarded = ['id'];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function scopeForMember(Builder $query, User $member): void
    {
        $query->where(fn ($query) => $query->where('member_id', $member->id)
            ->orWhereIn('listing_id', Listing::where('owner_id', $member->id)->select('id')));
    }

    public function other(User $member): User
    {
        if ($member->id === $this->member_id) {
            return $this->listing->owner;
        }
        abort_unless($member->id === $this->listing->owner_id, 403);

        return $this->member;
    }
}
