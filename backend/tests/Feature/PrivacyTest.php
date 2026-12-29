<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Services\CategorySuggestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
    }

    private function account(string $role = 'student'): User
    {
        $user = User::whereDemoRole($role)->firstOrFail();
        auth()->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    public function test_management_entry_and_personal_details_are_private(): void
    {
        $this->get('/admin')->assertRedirect(config('app.frontend_url').'/login');
        $this->account();
        $this->get('/admin')->assertForbidden()->assertSee('/home');
        $this->getJson('/api/session')->assertJsonPath('user.panel_access', false);
        $this->getJson('/api/listings')->assertJsonMissingPath('0.owner.university_id')
            ->assertJsonMissingPath('0.owner.is_admin')->assertJsonMissingPath('0.owner.panel_access');
        $this->postJson('/api/demo-login', ['role' => 'student', 'is_admin' => true, 'roles' => ['Administrator']])
            ->assertUnprocessable();
        $this->account('admin');
        $this->getJson('/api/session')->assertJsonPath('user.panel_access', true);
    }

    public function test_chat_presence_uses_any_recent_session_and_respects_blocks_in_both_directions(): void
    {
        config(['session.driver' => 'database']);
        $this->freezeTime();
        $buyer = $this->account();
        $listing = Listing::whereSeedKey('laptop')->firstOrFail();
        $this->postJson("/api/listings/$listing->id/conversations", ['body' => 'Hello'])
            ->assertOk()->assertJsonPath('other_online', false);

        $session = ['user_id' => $listing->owner_id, 'payload' => ''];
        DB::table('sessions')->insert([
            $session + ['id' => 'old', 'last_activity' => now()->subMinutes(5)->timestamp],
            $session + ['id' => 'active', 'last_activity' => now()->timestamp],
        ]);
        $this->getJson('/api/conversations?q=laptop')->assertOk()->assertJsonPath('0.other_online', true);
        $this->getJson("/api/listings/$listing->id")->assertJsonMissingPath('owner.other_online');
        $this->travel(61)->seconds();
        $this->getJson('/api/conversations')->assertJsonPath('0.other_online', false);

        DB::table('sessions')->where('id', 'active')->update(['last_activity' => now()->timestamp]);
        $this->putJson("/api/blocks/$listing->owner_id")->assertNoContent();
        $this->getJson('/api/conversations')->assertJsonPath('0.other_online', null);
        $this->account('lecturer');
        $this->getJson('/api/conversations')->assertJsonPath('0.other_online', null);
        $this->putJson("/api/blocks/$buyer->id")->assertNoContent();
        $this->account();
        $this->deleteJson("/api/blocks/$listing->owner_id")->assertNoContent();
        $this->getJson('/api/conversations')->assertJsonPath('0.other_online', null);
    }

    public function test_blocks_apply_in_both_directions_preserve_reports_and_history_and_respect_other_blocks(): void
    {
        $buyer = $this->account();
        $listing = Listing::whereSeedKey('laptop')->firstOrFail();
        $url = "/api/listings/$listing->id/conversations";
        $chat = $this->postJson($url, ['body' => 'Hello'])->assertOk()->assertJsonPath('can_message', true)->json('id');
        $history = "/api/conversations/$chat/messages";
        $block = '/api/blocks/'.$listing->owner_id;
        $this->putJson('/api/blocks/'.$buyer->id)->assertUnprocessable();
        $this->putJson($block)->assertNoContent();
        $this->putJson($block)->assertNoContent();
        $this->getJson('/api/conversations')->assertJsonPath('0.blocked_by_me', true)->assertJsonPath('0.can_message', false);
        $this->postJson($url, ['body' => 'Blocked'])->assertForbidden();
        $this->account('lecturer');
        $this->postJson($history, ['body' => 'Blocked too'])->assertForbidden();
        $this->postJson('/api/reports', ['target_type' => 'user', 'target_id' => $buyer->id, 'reason' => 'Review this contact'])->assertCreated();
        $this->getJson($history)->assertJsonCount(1)->assertJsonPath('0.body', 'Hello');
        $this->putJson('/api/blocks/'.$buyer->id)->assertNoContent();
        $this->account();
        $this->deleteJson($block)->assertNoContent();
        $this->postJson($history, ['body' => 'Still blocked'])->assertForbidden();
        $this->assertDatabaseCount('messages', 1);
        $this->account('lecturer');
        $this->deleteJson('/api/blocks/'.$buyer->id)->assertNoContent();
        $this->postJson($history, ['body' => 'Okay'])->assertCreated();
        $this->patchJson('/api/listings/'.$listing->id.'/status', ['status' => 'sold'])->assertOk();
        $this->account();
        $this->getJson('/api/conversations')->assertJsonPath('0.status', 'sold')->assertJsonPath('0.can_message', false);
        $this->postJson($history, ['body' => 'Already closed'])->assertUnprocessable();
        $this->postJson($url, ['body' => 'Reopen'])->assertUnprocessable();
        $this->getJson($history)->assertJsonCount(2);
        $this->account('admin');
        $this->getJson($history)->assertForbidden();
        $this->postJson($history, ['body' => 'Admin override'])->assertForbidden();
    }

    public function test_local_suggestions_limit_requests_per_user_without_restricting_manual_posting(): void
    {
        $this->account();
        $url = '/api/category-suggestion';
        config(['suggestions.mode' => 'sample', 'suggestions.per_minute' => 1]);
        $this->postJson($url, ['text' => 'Computer'])->assertOk();
        $this->postJson($url, ['text' => 'Computer'])->assertTooManyRequests();
        $this->account('lecturer');
        $this->postJson($url, ['text' => 'Computer'])->assertOk();
        config(['suggestions.mode' => 'off']);
        $this->getJson('/api/session')->assertJsonPath('category_suggestions', false);
        $this->postJson('/api/listings', [
            'type' => 'sale', 'price' => 12, 'currency' => 'USD', 'title' => 'Manual book', 'description' => 'A manual',
            'condition' => 'New', 'location' => 'Library', 'category' => 'Books',
        ])->assertCreated();
        $this->getJson('/api/listings?q=manual')->assertJsonCount(1);
        $this->assertDatabaseCount('suggestion_attempts', 2);
    }

    public function test_offline_suggestions_use_only_active_ids_and_never_write_a_listing_or_store_text(): void
    {
        Http::preventStrayRequests();
        $this->account();
        $url = '/api/category-suggestion';
        config(['suggestions.mode' => 'off']);
        $this->postJson($url, ['text' => 'book'])->assertNotFound();
        config(['suggestions.mode' => 'sample']);
        $this->getJson('/api/session')->assertJsonPath('category_suggestions', true);
        $books = DB::table('categories')->where('name', 'Books')->value('id');
        foreach (['Python textbook, third edition, pencil notes', 'សៀវភៅសិក្សា', 'Python សៀវភៅ'] as $text) {
            $this->postJson($url, compact('text'))->assertExactJson(['category_id' => $books, 'category' => 'Books']);
        }
        $other = Listing::whereSeedKey('books')->firstOrFail();
        $this->postJson($url, ['listing_id' => $other->id, 'text' => 'Book'])->assertForbidden();
        foreach (['contact@example.org', 'Telegram @someone', 'Norton ID NU123456', 'demo-student', 'meet at library', 'Room G_102 pickup', 'NU1B99', '012 345 678', '០៩៨ ៧៧០ ៥៥៦'] as $text) {
            $this->postJson($url, compact('text'))->assertUnprocessable();
        }
        DB::table('categories')->where('id', $books)->update(['active' => false]);
        $this->postJson($url, ['text' => 'Python book'])->assertStatus(503);
        foreach (['invalid', 'timeout'] as $mode) {
            config(['suggestions.mode' => $mode]);
            $this->postJson($url, ['text' => 'laptop'])->assertStatus(503);
        }
        $this->assertDatabaseCount('listings', 12);
        $this->assertDatabaseCount('suggestion_attempts', 6);
        $this->assertStringNotContainsString('Python', DB::table('suggestion_attempts')->get()->toJson());
        $this->app['env'] = 'production';
        config(['suggestions.mode' => 'sample']);
        $this->assertFalse(CategorySuggestions::enabled());
    }
}
