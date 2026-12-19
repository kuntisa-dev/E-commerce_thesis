<?php

namespace Tests\Feature;

use App\Models\DonationRequest;
use App\Models\Listing;
use App\Models\Notice;
use App\Models\User;
use App\Services\Handoffs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HandoffTest extends TestCase
{
    use RefreshDatabase;

    private Listing $books;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->books = Listing::where('seed_key', 'books')->firstOrFail();
        $this->travelTo(now()->startOfSecond());
    }

    private function login(string $role): void
    {
        Auth::forgetGuards();
        $this->actingAs(User::where('demo_role', $role)->firstOrFail(), 'web');
    }

    private function requestCopy(string $role): string
    {
        $this->login($role);
        $id = $this->postJson('/api/listings/'.$this->books->id.'/requests')->assertCreated()->json('id');

        return "/api/requests/$id";
    }

    public function test_one_collection_and_one_expiry_release_exactly_one_copy_even_after_retries(): void
    {
        $a = $this->requestCopy('student');
        $b = $this->requestCopy('lecturer');
        $this->login('admin');
        $this->patchJson($a, ['action' => 'approve'])->assertForbidden();
        $this->login('staff');
        $this->patchJson($a, ['action' => 'approve'])->assertOk()
            ->assertJsonPath('location', 'DCS Room')->assertJsonPath('deadline_at', now()->addHours(72)->toISOString());
        $this->patchJson($b, ['action' => 'approve', 'deadline_at' => now()->addHour()->toISOString()])
            ->assertOk()->assertJsonPath('listing.available_quantity', 1);
        $this->patchJson($b, ['action' => 'approve'])->assertUnprocessable();
        $this->patchJson($a, ['action' => 'collect'])->assertOk()->assertJsonPath('listing.available_quantity', 1);
        $this->patchJson($a, ['action' => 'collect'])->assertUnprocessable();
        $before = Notice::count();
        $this->travel(1)->hour();
        $this->artisan('donations:expire')->assertSuccessful();
        $this->artisan('donations:expire')->assertSuccessful();
        $this->assertDatabaseCount('notifications', $before + 2);
        $this->assertSame(1, DonationRequest::where('status', 'collected')->count());
        $this->assertSame(1, DonationRequest::where('status', 'expired')->count());
        $this->getJson('/api/listings/'.$this->books->id)->assertJsonPath('available_quantity', 2);
        $this->requestCopy('lecturer');
    }

    public function test_deadline_wins_over_late_collection_even_when_the_scheduler_is_delayed(): void
    {
        $a = $this->requestCopy('student');
        $this->login('staff');
        $this->patchJson($a, ['action' => 'approve', 'deadline_at' => now()->toISOString()])->assertUnprocessable();
        $this->patchJson($a, ['action' => 'approve', 'deadline_at' => now()->addMinute()->toISOString()])->assertOk();
        $this->travel(1)->minute();
        $this->patchJson($a, ['action' => 'collect'])->assertUnprocessable();
        $this->assertDatabaseHas('donation_requests', ['status' => 'expired']);
        $this->getJson('/api/listings/'.$this->books->id)->assertJsonPath('available_quantity', 3);
    }

    public function test_closed_room_pauses_two_copies_until_reconfirmed_and_retains_the_original_agreement(): void
    {
        $a = $this->requestCopy('student');
        $b = $this->requestCopy('lecturer');
        $this->login('staff');
        $this->patchJson($a, ['action' => 'approve'])->assertOk();
        $this->patchJson($b, ['action' => 'approve'])->assertOk();
        $before = Notice::count();
        DB::transaction(function () {
            DB::table('pickup_locations')->where('name', 'DCS Room')->update(['active' => false]);
            Handoffs::closeRoom('DCS Room');
        });
        $this->assertDatabaseCount('notifications', $before + 4);
        $this->travel(4)->days();
        $this->artisan('donations:expire')->assertSuccessful();
        $this->getJson('/api/requests')->assertJsonPath('0.status', 'paused')
            ->assertJsonPath('0.location', 'DCS Room')->assertJsonPath('0.can_propose', true)
            ->assertJsonPath('0.listing.available_quantity', 1);
        $this->patchJson('/api/listings/'.$this->books->id, ['quantity' => 1])->assertJsonValidationErrors('quantity');
        $this->patchJson($a, ['action' => 'collect'])->assertUnprocessable();
        $plan = ['action' => 'propose', 'location' => 'Library', 'collection_times' => 'Monday noon', 'deadline_at' => now()->addDay()->toISOString()];
        $this->patchJson($a, ['location' => 'DCS Room'] + $plan)->assertUnprocessable();
        $proposal = $this->patchJson($a, $plan)->assertOk()->assertJsonPath('status', 'paused')
            ->assertJsonPath('location', 'DCS Room')->assertJsonPath('proposal.location', 'Library')->json('proposal');
        $this->patchJson($a, ['action' => 'accept', 'proposal' => $proposal])->assertForbidden();
        $this->patchJson($b, ['action' => 'cancel'])->assertOk()->assertJsonPath('listing.available_quantity', 2);
        $this->login('student');
        $this->postJson('/api/listings/'.$this->books->id.'/requests')->assertUnprocessable();
        $this->patchJson($a, $plan)->assertForbidden();
        $this->getJson('/api/requests')->assertJsonPath('0.can_accept', true);
        $this->getJson('/api/notifications')->assertJsonPath('0.action', 'requests');
        $this->patchJson($a, ['action' => 'accept', 'proposal' => $proposal])->assertOk()->assertJsonPath('status', 'approved')
            ->assertJsonPath('location', 'Library')->assertJsonPath('proposal', null)
            ->assertJsonPath('deadline_at', $plan['deadline_at']);
        $this->assertDatabaseHas('donation_request_events', ['from_status' => 'paused', 'to_status' => 'approved', 'location' => 'Library']);
        $this->assertDatabaseHas('donation_request_events', ['from_status' => 'pending', 'to_status' => 'approved', 'location' => 'DCS Room']);
    }

    public function test_only_a_current_reservation_reveals_the_donors_private_instructions(): void
    {
        $a = $this->requestCopy('student');
        $b = $this->requestCopy('lecturer');
        $this->login('staff');
        $this->patchJson($a, ['action' => 'approve'])->assertOk();
        $this->patchJson($b, ['action' => 'approve'])->assertOk();
        $this->login('student');
        $this->getJson('/api/requests')->assertJsonPath('0.listing.instructions', $this->books->instructions);
        $this->login('staff');
        $this->patchJson($a, ['action' => 'collect'])->assertOk();
        DB::transaction(fn () => Handoffs::closeRoom('DCS Room'));
        $this->patchJson('/api/listings/'.$this->books->id, ['instructions' => 'New private details'])->assertOk();
        foreach (['student', 'lecturer'] as $role) {
            $this->login($role);
            $this->getJson('/api/requests')->assertJsonPath('0.listing.instructions', null);
            $this->getJson('/api/listings/'.$this->books->id)->assertJsonPath('instructions', null)->assertJsonPath('available_quantity', 1);
        }
    }

    public function test_inactive_settings_leave_existing_references_but_cannot_be_used_for_new_posts_or_approvals(): void
    {
        $a = $this->requestCopy('student');
        $this->login('staff');
        $this->getJson('/api/options')->assertJsonPath('category_ids.Books', DB::table('categories')->where('name', 'Books')->value('id'));
        DB::table('categories')->where('name', 'Books')->update(['active' => false]);
        DB::table('pickup_locations')->where('name', 'DCS Room')->update(['active' => false]);
        $this->getJson('/api/options')->assertJsonMissing(['Books'])->assertJsonMissing(['DCS Room']);
        $this->postJson('/api/listings', $this->books->toArray())->assertJsonValidationErrors(['location', 'category']);
        $this->patchJson('/api/listings/'.$this->books->id, ['title' => 'Updated'])->assertOk()->assertJsonPath('location', 'DCS Room');
        $this->patchJson($a, ['action' => 'approve'])->assertUnprocessable();
    }

    public function test_replayed_proposals_do_not_duplicate_notices_and_only_the_latest_plan_can_be_accepted(): void
    {
        $a = $this->requestCopy('student');
        $this->login('staff');
        $this->patchJson($a, ['action' => 'approve'])->assertOk();
        DB::transaction(fn () => Handoffs::closeRoom('DCS Room'));
        $plan = ['action' => 'propose', 'location' => 'Library', 'collection_times' => 'Noon', 'deadline_at' => now()->addDay()->toISOString()];
        $earlier = $this->patchJson($a, $plan)->assertOk()->json('proposal');
        $count = Notice::count();
        $this->patchJson($a, $plan)->assertOk();
        $this->assertDatabaseCount('notifications', $count);
        $latest = $this->patchJson($a, ['collection_times' => '7am'] + $plan)->assertOk()->json('proposal');
        $this->login('student');
        $this->patchJson($a, ['action' => 'accept'])->assertJsonValidationErrors('proposal');
        $this->patchJson($a, ['action' => 'accept', 'proposal' => $earlier])->assertUnprocessable();
        $this->patchJson($a, ['action' => 'accept', 'proposal' => $latest])->assertOk()->assertJsonPath('collection_times', '7am');
    }
}
