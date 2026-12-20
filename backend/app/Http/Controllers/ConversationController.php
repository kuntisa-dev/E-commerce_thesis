<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Notice;
use App\Models\User;
use App\Services\Contacts;
use App\Support\ResultPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ConversationController
{
    public function index(Request $request)
    {
        Gate::authorize('messages.read');
        $member = $request->user();
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'listing_id' => 'sometimes|integer|min:1',
            'conversation_id' => 'sometimes|integer|min:1',
        ]);
        $query = Conversation::forMember($member)
            ->when($filters['listing_id'] ?? null, fn ($chats, $id) => $chats->where('listing_id', $id))
            ->when($filters['conversation_id'] ?? null, fn ($chats, $id) => $chats->whereKey($id))
            ->with(['listing.owner', 'member'])
            ->addSelect(['last_message' => Message::select('body')->whereColumn('conversation_id', 'conversations.id')
                ->latest('id')->limit(1)])
            ->latest('updated_at')->latest('id');
        if (isset($filters['q'])) {
            // Match only the listing and the other participant, inside the membership scope.
            $pattern = '%'.strtr(mb_strtolower($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $contact = fn ($user) => $user->whereKeyNot($member->id)
                ->whereRaw("lower(name) LIKE ? ESCAPE '!'", [$pattern]);
            $query->where(fn ($match) => $match
                ->whereHas('listing', fn ($listing) => $listing->whereRaw("lower(title) LIKE ? ESCAPE '!'", [$pattern]))
                ->orWhereHas('listing.owner', $contact)
                ->orWhereHas('member', $contact));
        }
        $page = ResultPage::from($request, $query, limit: 24);
        $contacts = $page->items->map(fn ($chat) => $chat->other($member)->id)->unique()->all();
        $blocks = Contacts::blocks($member->id, $contacts);

        return $page->respond($page->items->map(fn ($chat) => $this->summary($chat, $member, $chat->last_message, $blocks)));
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
            $message = $this->append($request, $chat);

            return $this->summary($chat, $member, $message->body, []);
        });
    }

    public function history(Request $request, Conversation $conversation)
    {
        Gate::authorize('view', $conversation);

        $page = ResultPage::from($request, $conversation->messages()->latest('id'), limit: 50);

        return $page->respond($page->items->reverse()->values());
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
        abort_if(Contacts::blocks($member->id, [$other->id]), 403, 'Messages are unavailable for this contact.');
        abort_if(! $other->isActive() || ! $this->open($chat->listing), 422, 'This conversation is closed.');
        $data = $request->validate(['body' => 'required|string|max:3000']);
        $message = $chat->messages()->create(['sender_id' => $member->id, ...$data]);
        $chat->touch();
        Notice::send($other->id, $chat->listing, "$member->name sent a message about ".$chat->listing->title.'.', $chat->id);

        return $message;
    }

    private function summary(Conversation $chat, User $member, string $lastMessage, array $blocks): array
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
            'last_message' => $lastMessage,
        ];
    }
}
