<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('members.{id}', fn (User $user, int $id) => $id === $user->id && $user->can('messages.read'));
Broadcast::channel('conversations.{id}', fn (User $user, int $id) => ($chat = Conversation::find($id)) && $user->can('view', $chat));
