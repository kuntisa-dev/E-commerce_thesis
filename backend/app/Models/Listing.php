<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Listing extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['price' => 'float'];

    protected $attributes = ['status' => 'available'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('id');
    }

    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(DonationRequest::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['available', 'reserved'])->whereHas('owner', fn ($owner) => $owner->active());
    }

    public function scopeForViewer(Builder $query, User $viewer): void
    {
        $query->with(['owner', 'photos'])->withCount([
            'requests as allocated' => fn ($requests) => $requests->allocated(),
        ])->withExists([
            'savedBy as saved' => fn ($users) => $users->whereKey($viewer->id),
            'requests as approved' => fn ($requests) => $requests->allocated()->where('requester_id', $viewer->id),
        ]);
    }

    public function visibleToMembers(): bool
    {
        return ! in_array($this->status, ['withdrawn', 'removed']) && $this->owner->isActive();
    }

    public function isDonation(): bool
    {
        return $this->type === 'donation';
    }

    public function isClosed(): bool
    {
        return ! in_array($this->status, ['available', 'reserved']);
    }

    /** Call inside a transaction while holding the listing row lock. */
    public function reconcileStock(): void
    {
        $allocated = $this->requests()->allocated()->count();
        if ($this->quantity < $allocated) {
            throw ValidationException::withMessages(['quantity' => 'The total must include reserved and collected copies.']);
        }
        $this->status = match (true) {
            $this->quantity > $allocated => 'available',
            $this->requests()->where('status', 'approved')->exists() => 'reserved',
            default => 'completed',
        };
        $this->save();
        if ($this->status === 'completed') {
            $this->closeRequests('declined');
        }
    }

    /** The caller must hold the same row lock used for approvals. */
    public function close(string $status): void
    {
        $this->update(['status' => $status]);
        $this->closeRequests('cancelled');
    }

    private function closeRequests(string $decision): void
    {
        foreach ($this->requests()->where('active', true)->get() as $request) {
            $request->update(['status' => $decision]);
            Notice::send($request->requester_id, $this, "Request for $this->title was $decision because the listing closed.");
        }
    }
}
