<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

final class ConversationPolicy
{
    public function view(User $user, Conversation $chat): bool
    {
        return $user->can('messages.read') &&
            ($user->id === $chat->member_id || $user->id === $chat->listing->owner_id);
    }

    public function send(User $user, Conversation $chat): bool
    {
        return $this->view($user, $chat) && $user->can('messages.send');
    }
}
