<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('members.{id}', fn (User $user, int $id) => $user->isActive() && $id === $user->id);
Broadcast::channel('conversations.{id}', fn (User $user, int $id) => $user->isActive() && Conversation::forMember($user)->whereKey($id)->exists());
