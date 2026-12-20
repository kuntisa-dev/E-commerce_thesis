<?php

namespace App\Models;

use App\Services\StudyArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Listing extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['price' => 'float', 'study_area_manual' => 'boolean', 'study_areas' => 'array', 'target_year' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (Listing $listing) {
            if (! $listing->study_area_manual && $listing->isDirty(['title', 'description', 'category', 'study_areas', 'study_area_manual'])) {
                $listing->study_areas = StudyArea::suggest(
                    $listing->title, $listing->description ?? '', $listing->category,
                    $listing->category === 'Books' ? StudyArea::profile($listing->owner) : null,
                );
            }
            if ($listing->isDirty('study_areas')) {
                $listing->study_area = $listing->study_areas[0];
            }
        });
    }

    protected $attributes = ['status' => 'available', 'moderation_status' => 'visible'];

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

    public function scopeDiscoverable(Builder $query): void
    {
        $query->where('moderation_status', 'visible')->whereIn('status', ['available', 'reserved']);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->discoverable()->whereHas('owner', fn ($owner) => $owner->active());
    }

    public function scopeForViewer(Builder $query, User $viewer): void
    {
        $query->with(['owner', 'photos'])->withCount([
            'requests as allocated' => fn ($requests) => $requests->allocated(),
        ])->withExists([
            'savedBy as saved' => fn ($users) => $users->whereKey($viewer->id),
            'requests as approved' => fn ($requests) => $requests->where('status', 'approved')
                ->where('deadline_at', '>', now())->where('requester_id', $viewer->id),
        ]);
    }

    public function visibleToMembers(): bool
    {
        return $this->status !== 'withdrawn' && $this->moderation_status === 'visible' && $this->owner->isActive();
    }

    public function canAppeal(): bool
    {
        return $this->moderation_status === 'removed' && ModerationAction::where('listing_id', $this->id)
            ->where('action', 'remove')->latest('id')->first()?->review === null;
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
            $this->requests()->whereIn('status', ['approved', 'paused'])->exists() => 'reserved',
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

    public function closeRequests(string $decision): void
    {
        foreach ($this->requests()->open()->lockForUpdate()->get() as $request) {
            $request->transition($decision, 'Listing closed');
            Notice::send($request->requester_id, $this, "Request for $this->title was $decision because the listing closed.", action: 'requests');
        }
    }
}
