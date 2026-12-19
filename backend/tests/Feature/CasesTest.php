<?php

namespace Tests\Feature;

use App\Filament\Pages\Cases;
use App\Models\Listing;
use App\Models\Notice;
use App\Models\Report;
use App\Models\User;
use App\Services\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CasesTest extends TestCase
{
    use RefreshDatabase;

    private Listing $laptop;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->laptop = Listing::where('seed_key', 'laptop')->firstOrFail();
        $this->admin = User::where('demo_role', 'admin')->firstOrFail();
    }

    private function login(string $role, ?string $grant = null): User
    {
        Auth::forgetGuards();
        $user = User::where('demo_role', $role)->firstOrFail();
        if ($grant) {
            Access::assign($this->admin, $user, DB::table('roles')->where('name', $grant)->value('id'), 'Case duty');
        }
        $this->actingAs($user, 'web');

        return $user;
    }

    private function report(Listing $listing): int
    {
        return $this->postJson('/api/reports', [
            'target_type' => 'listing', 'target_id' => $listing->id, 'reason' => 'Duplicate post', 'details' => 'Two listings this week.',
        ])->assertCreated()->json('id');
    }

    public function test_reporters_and_listing_owners_cannot_decide_a_group_and_reader_cannot_remove(): void
    {
        $this->login('student');
        $id = $this->report($this->laptop);
        $this->report($this->laptop);
        $this->assertDatabaseCount('reports', 2);
        $this->assertDatabaseHas('reports', ['parent_id' => $id, 'details' => 'Two listings this week.']);
        $this->get('/admin/cases')->assertForbidden();
        $this->login('staff', 'Report Reviewer');
        $this->get('/admin/cases')->assertOk()->assertSee('Two listings this week.')->assertDontSee('Remove listing')->assertDontSee('demo-lecturer');
        Livewire::test(Cases::class)->set("reasons.$id", 'Invalid')->call('decide', 'remove', $id)->assertForbidden();
        foreach (['student', 'lecturer'] as $role) {
            $this->login($role, 'Moderator');
            Livewire::test(Cases::class)->set("reasons.$id", 'Invalid')->call('decide', 'resolve', $id)->assertForbidden();
            Livewire::test(Cases::class)->set("reasons.$id", 'Invalid')->call('decide', 'remove', $id)->assertForbidden();
        }
        $this->assertSame(2, Report::whereNull('reviewed_at')->count());
        $this->assertSame('visible', $this->laptop->fresh()->moderation_status);
        $this->login('admin');
        Livewire::test(Cases::class)->call('decide', 'resolve', $id)->assertHasErrors(["reasons.$id"])
            ->set("reasons.$id", 'Different products')->call('decide', 'resolve', $id)->assertHasNoErrors();
        $this->assertSame(0, Report::whereNull('reviewed_at')->count());
        $this->assertDatabaseHas('audit_logs', ['reason' => 'Different products']);
        $this->assertStringNotContainsString('Dara Sok', Notice::where('user_id', $this->laptop->owner_id)->firstOrFail()->body);
    }

    public function test_independent_reversal_does_not_reopen_a_sold_item(): void
    {
        $path = '/api/listings/'.$this->laptop->id;
        $this->login('student');
        $id = $this->report($this->laptop);
        $this->login('lecturer');
        $this->patchJson("$path/status", ['status' => 'sold'])->assertOk();
        $this->login('staff', 'Moderator');
        Livewire::test(Cases::class)->set("reasons.$id", 'Duplicate')->call('decide', 'remove', $id)
            ->assertHasNoErrors()->set("reasons.$id", 'Case closed')->call('decide', 'resolve', $id)->assertHasNoErrors();
        $this->getJson($path)->assertNotFound();
        $this->postJson("$path/appeal", ['reason' => 'No'])->assertForbidden();
        $this->login('lecturer');
        $this->getJson($path)->assertJsonPath('status', 'sold')->assertJsonPath('moderation_status', 'removed')->assertJsonPath('can_appeal', true);
        $this->getJson('/api/notifications')->assertJsonPath('0.action', 'mine');
        $review = $this->postJson("$path/appeal", ['reason' => 'These are different items'])->assertCreated()->json('id');
        $this->postJson("$path/appeal", ['reason' => 'Retry'])->assertUnprocessable();
        $this->login('admin');
        Livewire::test(Cases::class)->set('tab', 'appeals')->assertSee('These are different items')
            ->set("reasons.$review", 'Verified distinct')->call('decide', 'restore', $review)->assertHasNoErrors();
        $this->assertDatabaseHas('listings', ['id' => $this->laptop->id, 'status' => 'sold', 'moderation_status' => 'visible']);
        $this->assertDatabaseHas('audit_logs', ['reason' => 'Duplicate']);
        $this->assertDatabaseHas('audit_logs', ['reason' => 'Verified distinct']);
        $this->login('lecturer');
        $this->patchJson("$path/status", ['status' => 'available'])->assertUnprocessable();
        $this->getJson('/api/listings?q=laptop')->assertJsonCount(0);
    }

    public function test_unavailable_independent_reviewer_escalates_the_owners_appeal(): void
    {
        $this->login('student');
        $id = $this->report($this->laptop);
        $this->login('admin');
        Livewire::test(Cases::class)->set("reasons.$id", 'Duplicate')->call('decide', 'remove', $id)->assertHasNoErrors();
        $this->login('lecturer');
        $review = $this->postJson('/api/listings/'.$this->laptop->id.'/appeal', ['reason' => 'Review'])->assertCreated()->json('id');
        $this->login('admin');
        Livewire::test(Cases::class)->set('tab', 'appeals')->assertSee('Escalated')
            ->set("reasons.$review", 'Undo')->call('decide', 'restore', $review)->assertForbidden();
        $this->assertNotNull(DB::table('review_requests')->where('id', $review)->value('escalated_at'));
        $this->assertDatabaseHas('review_requests', ['id' => $review, 'reviewed_at' => null]);
    }

    public function test_removal_pauses_reservations_and_upholding_it_releases_all_outstanding_requests(): void
    {
        $id = Listing::where('seed_key', 'books')->value('id');
        $path = "/api/listings/$id";
        $this->login('student');
        $a = $this->postJson("$path/requests")->assertCreated()->json('id');
        $this->login('admin');
        $b = $this->postJson("$path/requests")->assertCreated()->json('id');
        $this->login('staff');
        $this->patchJson("/api/requests/$a", ['action' => 'approve'])->assertOk();
        $this->login('lecturer', 'Moderator');
        $this->login('student');
        $report = $this->report(Listing::findOrFail($id));
        $this->login('lecturer');
        Livewire::test(Cases::class)->set("reasons.$report", 'Duplicate')->call('decide', 'remove', $report)->assertHasNoErrors();
        $this->getJson('/api/listings?q=Python')->assertJsonCount(0);
        $this->login('staff');
        $this->getJson('/api/requests')->assertJsonPath('1.status', 'paused')->assertJsonPath('1.can_propose', false);
        $this->patchJson("/api/requests/$b", ['action' => 'approve'])->assertUnprocessable();
        $review = $this->postJson("$path/appeal", ['reason' => 'Review'])->assertCreated()->json('id');
        $this->login('admin');
        Livewire::test(Cases::class)->set('tab', 'appeals')->set("reasons.$review", 'Confirmed duplicate')->call('decide', 'uphold', $review)->assertHasNoErrors();
        $this->assertDatabaseHas('donation_requests', ['id' => $a, 'status' => 'cancelled']);
        $this->assertDatabaseHas('donation_requests', ['id' => $b, 'status' => 'cancelled']);
    }

    public function test_reporter_cannot_review_an_appeal_for_a_removal_made_from_the_listings_tab(): void
    {
        $reporter = $this->login('student');
        $this->report($this->laptop);
        $role = Access::create($this->admin, 'Appeal reviewer', 'Independent review', 'Pilot');
        Access::edit($this->admin, $role, 'Appeal reviewer', 'Independent review',
            ['panel.access', 'reports.review', 'reports.resolve', 'listings.restore'], 'Pilot');
        Access::assign($this->admin, $reporter, $role, 'Pilot');
        $this->login('admin');
        $id = $this->laptop->id;
        Livewire::test(Cases::class)->set('tab', 'listings')->set("reasons.$id", 'Incorrect price')
            ->call('decide', 'removeListing', $id)->assertHasNoErrors();
        $this->login('lecturer');
        $appeal = $this->postJson("/api/listings/$id/appeal", ['reason' => 'Correct price'])->assertCreated()->json('id');
        $this->assertDatabaseHas('review_requests', ['id' => $appeal, 'assigned_to' => null]);
        $this->login('student');
        foreach (['restore', 'uphold'] as $action) {
            Livewire::test(Cases::class)->set('tab', 'appeals')->set("reasons.$appeal", 'Conflict')
                ->call('decide', $action, $appeal)->assertForbidden();
        }
        $this->assertDatabaseHas('review_requests', ['id' => $appeal, 'decision_id' => null]);
    }

    public function test_moderation_only_access_cannot_read_reports_and_reversal_requires_pickup_reconfirmation(): void
    {
        $member = $this->login('lecturer');
        $role = Access::create($this->admin, 'Listing operator', 'Review listings', 'Pilot');
        Access::edit($this->admin, $role, 'Listing operator', 'Review listings', ['panel.access', 'moderation.view', 'listings.remove'], 'Pilot');
        Access::assign($this->admin, $member, $role, 'Pilot');
        $listing = Listing::where('seed_key', 'books')->firstOrFail();
        $path = '/api/listings/'.$listing->id;
        $this->login('student');
        $this->report($listing);
        $request = '/api/requests/'.$this->postJson("$path/requests")->assertCreated()->json('id');
        $this->login('staff');
        $this->patchJson($request, ['action' => 'approve'])->assertOk();
        $this->login('lecturer');
        Livewire::test(Cases::class)->assertDontSee('Two listings this week.')->set('tab', 'reports')->assertForbidden();
        Livewire::test(Cases::class)->set("reasons.$listing->id", 'Misleading')->call('decide', 'removeListing', $listing->id)->assertHasNoErrors();
        $this->login('staff');
        $review = $this->postJson("$path/appeal", ['reason' => 'Review'])->assertCreated()->json('id');
        $this->login('admin');
        Livewire::test(Cases::class)->set('tab', 'appeals')->set("reasons.$review", 'Original valid')->call('decide', 'restore', $review)->assertHasNoErrors();
        $this->login('staff');
        $this->getJson('/api/requests')->assertJsonPath('0.status', 'paused')->assertJsonPath('0.can_propose', true);
        $this->patchJson($request, ['action' => 'collect'])->assertUnprocessable();
        $proposal = $this->patchJson($request, ['action' => 'propose', 'location' => 'Library', 'collection_times' => 'Noon', 'deadline_at' => now()->addDay()->toISOString()])->assertOk()->json('proposal');
        $this->login('student');
        $this->patchJson($request, ['action' => 'accept', 'proposal' => $proposal])->assertOk()->assertJsonPath('status', 'approved');
    }
}
