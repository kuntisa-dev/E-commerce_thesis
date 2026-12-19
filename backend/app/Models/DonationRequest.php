<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DonationRequest extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected $casts = ['deadline_at' => 'datetime', 'approved_at' => 'datetime', 'proposal' => 'array'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function scopeAllocated(Builder $query): void
    {
        $query->whereIn('status', ['approved', 'paused', 'collected']);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['pending', 'approved', 'paused']);
    }

    /** Save one immutable snapshot per transition while the listing is locked. */
    public function transition(string $status, string $reason, ?int $actor = null, array $pickup = []): void
    {
        $from = $this->exists ? $this->status : null;
        $this->fill($pickup + ['status' => $status, 'proposal' => null, 'pause_reason' => null])->save();
        DB::table('donation_request_events')->insert([
            'donation_request_id' => $this->id, 'actor_id' => $actor, 'from_status' => $from, 'to_status' => $status,
            'reason' => $reason, 'location' => $this->location, 'collection_times' => $this->collection_times,
            'deadline_at' => $this->deadline_at, 'proposal' => $this->getRawOriginal('proposal'), 'created_at' => now(),
        ]);
    }

    public function notifyBoth(Listing $listing, string $message): void
    {
        foreach ([$listing->owner_id, $this->requester_id] as $member) {
            Notice::send($member, $listing, $listing->title.' · '.$message, action: 'requests');
        }
    }

    public function canReschedule(): bool
    {
        return $this->status === 'paused' && ! $this->listing->isClosed()
            && $this->listing->visibleToMembers() && $this->requester->isActive();
    }
}
