<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Notice;
use App\Models\User;
use App\Services\Contacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityPaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Listing $books;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->student = User::whereDemoRole('student')->firstOrFail();
        $this->books = Listing::whereSeedKey('books')->firstOrFail();
        $this->actingAs($this->student, 'web');
    }

    private function chat(Listing $listing, User $member): Conversation
    {
        $chat = Conversation::create(['listing_id' => $listing->id, 'member_id' => $member->id]);
        $chat->messages()->create(['sender_id' => $member->id, 'body' => 'First message']);

        return $chat;
    }

    public function test_requests_page_in_both_directions_and_listing_filters_cannot_escape_membership(): void
    {
        $books = $this->books;
        $old = $books->requests()->create(['requester_id' => $this->student->id]);
        $books->requests()->create(['requester_id' => User::whereDemoRole('lecturer')->firstOrFail()->id]);
        $lamp = Listing::whereSeedKey('lamp')->firstOrFail();
        for ($i = 0; $i < 24; $i++) {
            $incoming = $lamp->requests()->create(['requester_id' => $books->owner_id, 'status' => 'declined']);
        }

        $this->getJson('/api/requests')->assertOk()->assertJsonCount(24)->assertHeader('X-Has-More', '1')
            ->assertJsonPath('0.id', $incoming->id)->assertJsonPath('0.listing.id', $lamp->id);
        $this->getJson('/api/requests?page=2')->assertOk()->assertJsonCount(1)->assertHeader('X-Has-More', '0')
            ->assertJsonPath('0.id', $old->id)->assertJsonPath('0.listing.instructions', null);
        $this->getJson("/api/requests?listing_id=$books->id")->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', $old->id);
        $this->getJson("/api/requests?listing_id=$lamp->id&open=1")->assertOk()->assertExactJson([]);
        $this->getJson('/api/requests?listing_id=-1')->assertUnprocessable()->assertJsonValidationErrors('listing_id');
    }

    public function test_a_tied_inbox_has_stable_pages_and_direct_lookups_are_private(): void
    {
        $this->freezeTime();
        $old = $this->chat($this->books, $this->student);
        $private = $this->chat($this->books, User::whereDemoRole('lecturer')->firstOrFail());
        for ($i = 0; $i < 23; $i++) {
            $book = $this->books->replicate(['seed_key']);
            $book->save();
            $this->chat($book, $this->student);
        }
        $incoming = $this->chat(Listing::whereSeedKey('lamp')->firstOrFail(), $this->books->owner);
        $this->getJson('/api/conversations')->assertOk()->assertJsonCount(24)->assertHeader('X-Has-More', '1')
            ->assertJsonPath('0.id', $incoming->id);
        $this->getJson('/api/conversations?page=2')->assertOk()->assertJsonCount(1)->assertHeader('X-Has-More', '0')
            ->assertJsonPath('0.id', $old->id);
        $this->getJson("/api/conversations?conversation_id=$old->id")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $old->id);
        $this->getJson("/api/conversations?conversation_id=$private->id")->assertOk()->assertExactJson([]);
        $this->getJson("/api/conversations?listing_id=$old->listing_id")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $old->id);
        $this->getJson('/api/conversations?conversation_id=bad')->assertUnprocessable()->assertJsonValidationErrors('conversation_id');
    }

    public function test_inbox_search_matches_the_other_member_or_listing_only_within_my_conversations(): void
    {
        $outgoing = $this->chat($this->books, $this->student);
        $lecturer = User::whereDemoRole('lecturer')->firstOrFail();
        $incoming = $this->chat(Listing::whereSeedKey('lamp')->firstOrFail(), $lecturer);
        $this->chat($this->books, $lecturer);

        foreach (['python', $this->books->owner->name] as $term) {
            $this->getJson('/api/conversations?q='.urlencode($term))->assertOk()
                ->assertJsonCount(1)->assertJsonPath('0.id', $outgoing->id);
        }
        $this->getJson('/api/conversations?q='.urlencode($lecturer->name))->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.id', $incoming->id);
        foreach ([$this->student->name, 'First message', '%'] as $term) {
            $this->getJson('/api/conversations?q='.urlencode($term))->assertOk()->assertExactJson([]);
        }
        $this->getJson('/api/conversations?q='.str_repeat('a', 121))->assertUnprocessable();
    }

    public function test_messages_start_at_the_latest_page_and_keep_chronological_order_on_older_pages(): void
    {
        $chat = $this->chat($this->books, $this->student);
        for ($i = 2; $i <= 52; $i++) {
            $chat->messages()->create(['sender_id' => $this->books->owner_id, 'body' => "Reply $i"]);
        }
        $path = "/api/conversations/$chat->id/messages";
        $this->getJson($path)->assertOk()->assertJsonCount(50)->assertHeader('X-Has-More', '1')
            ->assertJsonPath('0.body', 'Reply 3')->assertJsonPath('49.body', 'Reply 52');
        $this->getJson("$path?page=2")->assertOk()->assertJsonCount(2)->assertHeader('X-Has-More', '0')
            ->assertJsonPath('0.body', 'First message')->assertJsonPath('1.body', 'Reply 2');
        $this->getJson("/api/conversations?conversation_id=$chat->id")->assertOk()->assertJsonPath('0.last_message', 'Reply 52');
        $this->getJson("$path?page=0")->assertUnprocessable()->assertJsonValidationErrors('page');

        $private = $this->chat($this->books, User::whereDemoRole('lecturer')->firstOrFail());
        $this->getJson("/api/conversations/$private->id/messages?page=2")->assertForbidden();
    }

    public function test_blocks_are_scoped_to_the_requested_contacts_and_recognized_across_listings(): void
    {
        $books = $this->books;
        $this->chat($books, $this->student);
        $this->putJson("/api/blocks/$books->owner_id")->assertNoContent();
        $this->putJson('/api/blocks/'.User::whereDemoRole('lecturer')->firstOrFail()->id)->assertNoContent();
        $calculator = Listing::whereSeedKey('calculator')->firstOrFail();
        $this->getJson("/api/listings/$calculator->id")->assertOk()->assertJsonPath('blocked_by_me', true);
        $this->getJson('/api/listings')->assertJsonMissingPath('0.blocked_by_me');
        $this->getJson("/api/conversations?listing_id=$calculator->id")->assertOk()->assertExactJson([]);
        $this->getJson("/api/conversations?listing_id=$books->id")->assertOk()
            ->assertJsonPath('0.blocked_by_me', true)->assertJsonPath('0.can_message', false);
        $this->assertSame([$books->owner_id => true], Contacts::blocks($this->student->id, [$books->owner_id]));
        $this->assertSame([$this->student->id => false], Contacts::blocks($books->owner_id, [$this->student->id]));
    }

    public function test_notices_are_paged_per_member_and_mark_all_includes_older_unseen_pages(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Notice::create(['user_id' => $this->student->id, 'body' => "Notification $i"]);
        }
        $private = Notice::create(['user_id' => $this->books->owner_id, 'body' => 'Private']);
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(24)->assertHeader('X-Has-More', '1')
            ->assertJsonPath('0.body', 'Notification 25')->assertJsonPath('23.body', 'Notification 2');
        $this->postJson('/api/notifications/read')->assertNoContent();
        $this->getJson('/api/notifications?page=2')->assertOk()->assertJsonCount(1)->assertHeader('X-Has-More', '0')
            ->assertJsonPath('0.body', 'Notification 1')->assertJsonPath('0.read_at', fn ($time) => $time !== null);
        $this->assertNull($private->refresh()->read_at);
    }
}
