<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController
{
    public function index(Request $request)
    {
        $member = $request->user();

        return Conversation::forMember($member)
            ->with(['listing.owner', 'member', 'lastMessage'])
            ->latest('updated_at')->latest('id')->get()
            ->map(fn ($chat) => $this->summary($chat, $member));
    }

    public function store(Request $request, Listing $listing): array
    {
        $member = $request->user();
        abort_if($member->id === $listing->owner_id, 422, 'You cannot start a conversation with yourself.');

        return DB::transaction(function () use ($request, $member, $listing) {
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_if($current->isClosed(), 422, 'This listing is closed.');
            $chat = Conversation::firstOrCreate(['listing_id' => $current->id, 'member_id' => $member->id]);
            $this->append($request, $chat);

            return $this->summary($chat, $member);
        });
    }

    public function history(Request $request, Conversation $conversation)
    {
        $conversation->other($request->user());

        return $conversation->messages()->oldest('id')->get();
    }

    public function send(Request $request, Conversation $conversation): Message
    {
        return DB::transaction(fn () => $this->append($request, $conversation));
    }

    private function append(Request $request, Conversation $chat): Message
    {
        $member = $request->user();
        $other = $chat->other($member);
        abort_if(! $other->isActive() || in_array($chat->listing->status, ['removed', 'withdrawn']), 422, 'This conversation is closed.');
        $data = $request->validate(['body' => 'required|string|max:3000']);
        $message = $chat->messages()->create(['sender_id' => $member->id, ...$data]);
        $chat->touch();
        Notice::send($other->id, $chat->listing, "$member->name sent a message about ".$chat->listing->title.'.', $chat->id);

        return $message;
    }

    private function summary(Conversation $chat, User $member): array
    {
        return [
            ...$chat->only(['id', 'listing_id', 'updated_at']),
            'title' => $chat->listing->title,
            'other' => $chat->other($member),
            'last_message' => $chat->lastMessage->body,
        ];
    }
}
