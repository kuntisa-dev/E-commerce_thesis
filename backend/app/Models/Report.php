<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Report extends Model
{
    protected $guarded = ['id'];

    public function repeats(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function decision(): HasOne
    {
        return $this->hasOne(ModerationAction::class)->where('action', 'review');
    }

    public function hasConflict(User $actor): bool
    {
        return $this->user_id === $actor->id || $this->listing?->owner_id === $actor->id
            || $this->reporter_id === $actor->id || $this->repeats->contains('reporter_id', $actor->id);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
