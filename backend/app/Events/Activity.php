<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class Activity implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    public function __construct(private readonly int $memberId) {}

    public function broadcastWhen(): bool
    {
        return User::active()->whereKey($this->memberId)->exists();
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("members.$this->memberId");
    }

    public function broadcastAs(): string
    {
        return 'activity';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
