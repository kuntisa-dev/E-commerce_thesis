<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Notice;
use App\Models\User;
use App\Services\Contacts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ConversationController
{
    public function index(Request $request)
    {
        Gate::authorize('messages.read');
        $member = $request->user();
        $blocks = Contacts::blocks($member->id);

        return Conversation::forMember($member)
            ->with(['listing.owner', 'member', 'lastMessage'])
            ->latest('updated_at')->latest('id')->get()
            ->map(fn ($chat) => $this->summary($chat, $member, $blocks));
    }

    public function store(Request $request, Listing $listing): array
    {
        Gate::authorize('messages.send');
        $member = $request->user();
        abort_if($member->id === $listing->owner_id, 422, 'You cannot start a conversation with yourself.');

        return DB::transaction(function () use ($request, $member, $listing) {
            Contacts::lock($member->id, $listing->owner_id);
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_unless($this->open($current), 422, 'This listing is closed.');
            $chat = Conversation::firstOrCreate(['listing_id' => $current->id, 'member_id' => $member->id]);
            $chat->setRelation('listing', $current);
            $this->append($request, $chat);

            return $this->summary($chat, $member, Contacts::blocks($member->id));
        });
    }

    public function history(Conversation $conversation)
    {
        Gate::authorize('view', $conversation);

        return $conversation->messages()->oldest('id')->get();
    }

    public function send(Request $request, Conversation $conversation): Message
    {
        Gate::authorize('send', $conversation);

        return DB::transaction(function () use ($request, $conversation) {
            $member = $request->user();
            Contacts::lock($member->id, $conversation->other($member)->id);
            $conversation->unsetRelation('member');
            $conversation->setRelation('listing', Listing::lockForUpdate()->findOrFail($conversation->listing_id));

            return $this->append($request, $conversation);
        });
    }

    private function open(Listing $listing): bool
    {
        return ! $listing->isClosed() && $listing->visibleToMembers();
    }

    private function append(Request $request, Conversation $chat): Message
    {
        $member = $request->user();
        $other = $chat->other($member);
        abort_if(isset(Contacts::blocks($member->id)[$other->id]), 403, 'Messages are unavailable for this contact.');
        abort_if(! $other->isActive() || ! $this->open($chat->listing), 422, 'This conversation is closed.');
        $data = $request->validate(['body' => 'required|string|max:3000']);
        $message = $chat->messages()->create(['sender_id' => $member->id, ...$data]);
        $chat->touch();
        Notice::send($other->id, $chat->listing, "$member->name sent a message about ".$chat->listing->title.'.', $chat->id);

        return $message;
    }

    private function summary(Conversation $chat, User $member, array $blocks): array
    {
        $other = $chat->other($member);
        $listing = $chat->listing;

        return [
            ...$chat->only(['id', 'listing_id', 'updated_at']),
            'title' => $listing->title,
            'status' => $listing->moderation_status === 'removed' ? 'removed' : $listing->status,
            'other' => $other,
            'blocked_by_me' => $blocks[$other->id] ?? false,
            'can_message' => ! isset($blocks[$other->id]) && $this->open($listing) && $other->isActive(),
            'last_message' => $chat->lastMessage->body,
        ];
    }
}
