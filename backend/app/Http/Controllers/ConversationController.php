<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Notice;
use App\Models\User;
use App\Services\ChatAttachment;
use App\Services\Contacts;
use App\Services\VoiceClip;
use App\Support\ResultPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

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
        $presence = Contacts::presence(array_diff($contacts, array_keys($blocks)));

        return $page->respond($page->items->map(fn ($chat) => $this->summary($chat, $member, $chat->last_message, $blocks, $presence)));
    }

    public function store(Request $request, Listing $listing): array
    {
        Gate::authorize('messages.send');
        $member = $request->user();
        abort_if($member->id === $listing->owner_id, 422, 'You cannot start a conversation with yourself.');

        return $this->deliver($request, function (array $data) use ($member, $listing) {
            Contacts::lock($member->id, $listing->owner_id);
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_unless($this->open($current), 422, 'This listing is closed.');
            $chat = Conversation::firstOrCreate(['listing_id' => $current->id, 'member_id' => $member->id]);
            $chat->setRelation('listing', $current);
            $message = $this->append($member, $chat, $data);

            return $this->summary($chat, $member, $message->body, [], Contacts::presence([$current->owner_id]));
        });
    }

    public function history(Request $request, Conversation $conversation)
    {
        Gate::authorize('view', $conversation);

        $page = ResultPage::from($request, $conversation->messages()->latest('id'), limit: 50);

        return $page->respond($page->items->reverse()->values());
    }

    public function voice(Conversation $conversation, int $id)
    {
        Gate::authorize('view', $conversation);
        $path = $conversation->messages()->whereKey($id)->value('voice_path');
        abort_unless($path && Storage::exists($path), 404);

        return Storage::response($path, 'voice.wav', [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function attachment(Request $request, Conversation $conversation, int $id)
    {
        Gate::authorize('view', $conversation);
        $message = $conversation->messages()->whereKey($id)->firstOrFail();
        $path = $message->attachment_path;
        abort_unless($path && Storage::exists($path), 404);

        $photo = $message->attachment['type'] === 'photo';

        return Storage::response($path, $message->attachment['name'], [
            'Content-Type' => $photo ? 'image/webp' : 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $photo && ! $request->boolean('download') ? 'inline' : 'attachment');
    }

    public function send(Request $request, Conversation $conversation): Message
    {
        Gate::authorize('send', $conversation);

        $member = $request->user();

        return $this->deliver($request, function (array $data) use ($member, $conversation) {
            Contacts::lock($member->id, $conversation->other($member)->id);
            $conversation->unsetRelation('member');
            $conversation->setRelation('listing', Listing::lockForUpdate()->findOrFail($conversation->listing_id));

            return $this->append($member, $conversation, $data);
        });
    }

    private function deliver(Request $request, Closure $write): Message|array
    {
        $payload = $request->validate([
            'body' => 'required_without_all:voice,attachment|prohibits:voice,attachment|nullable|string|max:3000',
            'voice' => 'sometimes|file|max:1876',
            'attachment' => 'sometimes|bail|file|max:5120|prohibits:voice',
        ]);
        // Keep file I/O outside the contact locks. Recheck contact and listing
        // status inside the transaction and clean up a rejected upload.
        $data = match (true) {
            isset($payload['voice']) => VoiceClip::store($payload['voice']),
            isset($payload['attachment']) => ChatAttachment::store($payload['attachment']),
            default => $payload,
        };
        try {
            return DB::transaction(fn () => $write($data));
        } catch (Throwable $error) {
            $path = $data['voice_path'] ?? $data['attachment_path'] ?? null;
            if ($path) {
                rescue(fn () => Storage::delete($path));
            }
            throw $error;
        }
    }

    private function open(Listing $listing): bool
    {
        return ! $listing->isClosed() && $listing->visibleToMembers();
    }

    private function append(User $member, Conversation $chat, array $data): Message
    {
        $other = $chat->other($member);
        abort_if(Contacts::blocks($member->id, [$other->id]), 403, 'Messages are unavailable for this contact.');
        abort_if(! $other->isActive() || ! $this->open($chat->listing), 422, 'This conversation is closed.');
        $message = $chat->messages()->create(['sender_id' => $member->id, ...$data]);
        $chat->touch();
        Notice::send($other->id, $chat->listing, "$member->name sent a message about ".$chat->listing->title.'.', $chat->id);

        return $message;
    }

    private function summary(Conversation $chat, User $member, string $lastMessage, array $blocks, array $presence): array
    {
        $other = $chat->other($member);
        $listing = $chat->listing;

        return [
            ...$chat->only(['id', 'listing_id', 'updated_at']),
            'title' => $listing->title,
            'status' => $listing->moderation_status === 'removed' ? 'removed' : $listing->status,
            'other' => $other,
            'other_online' => $other->isActive() ? ($presence[$other->id] ?? null) : null,
            'blocked_by_me' => $blocks[$other->id] ?? false,
            'can_message' => ! isset($blocks[$other->id]) && $this->open($listing) && $other->isActive(),
            'last_message' => $lastMessage,
        ];
    }
}
