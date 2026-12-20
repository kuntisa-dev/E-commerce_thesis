<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageAccess;
use App\Models\User;
use App\Services\Access;
use App\Services\AssignmentReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ManagePeopleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private int $moderator;

    private int $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->admin = User::where('demo_role', 'admin')->firstOrFail();
        $this->member = User::where('demo_role', 'lecturer')->firstOrFail();
        $this->moderator = DB::table('roles')->where('name', 'Moderator')->value('id');
        $this->reviewer = DB::table('roles')->where('name', 'Report Reviewer')->value('id');
        $this->actingAs($this->admin);
    }

    public function test_review_combines_grants_and_revocations_before_applying_and_auditing_each_change(): void
    {
        Access::assign($this->admin, $this->member, $this->moderator, 'Cover');
        $changes = [$this->reviewer => true, $this->moderator => false];
        $deadline = now()->addDays(2)->startOfMinute();
        $expiry = $deadline->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $review = AssignmentReview::preview($this->admin, $this->member, $changes, $expiry, 'Rotate coverage');
        $this->assertSame(['Moderator'], $review['before']['reports.review']);
        $this->assertSame(['Report Reviewer'], $review['after']['reports.review']);
        $this->assertArrayNotHasKey('listings.remove', $review['after']);
        $this->assertTrue($this->member->can('listings.remove'));

        AssignmentReview::save($this->admin, $this->member, $changes, $expiry, 'Rotate coverage', $review);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.grant', 'reason' => 'Rotate coverage']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.revoke', 'reason' => 'Rotate coverage']);
        $this->assertDatabaseHas('user_roles', ['user_id' => $this->member->id, 'role_id' => $this->reviewer, 'ends_at' => $deadline->toDateTimeString()]);
        $this->assertFalse($this->member->can('listings.remove'));
        $this->assertTrue($this->member->can('reports.review'));
        $this->travelTo($deadline);
        $this->assertFalse($this->member->can('reports.review'));
    }

    public function test_a_new_expiration_on_an_existing_role_invalidates_a_pending_review(): void
    {
        Access::assign($this->admin, $this->member, $this->moderator, 'Cover');
        $changes = [$this->moderator => false, $this->reviewer => true];
        $review = AssignmentReview::preview($this->admin, $this->member, $changes, '', 'Outdated');
        Access::revoke($this->admin, $this->member, $this->moderator, 'Adjust shift');
        Access::assign($this->admin, $this->member, $this->moderator, 'Adjust shift', now()->addDays(2));
        try {
            AssignmentReview::save($this->admin, $this->member, $changes, '', 'Outdated', $review);
            $this->fail('An outdated review was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('preview', $e->errors());
        }
        $this->assertTrue($this->member->can('listings.remove'));
        $this->assertDatabaseMissing('audit_logs', ['reason' => 'Outdated']);
    }

    public function test_self_assignment_is_denied_at_review_even_for_an_administrator(): void
    {
        $this->expectException(ValidationException::class);
        AssignmentReview::preview($this->admin, $this->admin, [$this->moderator => true], '', 'Self assignment');
    }

    public function test_review_rejects_changes_to_role_grants_even_when_back_office_access_is_missing(): void
    {
        $role = Access::create($this->admin, 'Account assistant', 'Account support', 'Trial');
        $page = Livewire::test(ManageAccess::class)->call('switchTab', 'people')
            ->call('personOpen', $this->member->id)
            ->set('personChanges', [$role => true])->set('personReason', 'Assign assistant')
            ->call('personPreview')->assertHasNoErrors()->assertSee(__('people.unchanged'));

        Access::edit($this->admin, $role, 'Account assistant', 'Account support', ['users.suspend'], 'Expand duties');
        $page->call('personSave')->assertHasErrors(['preview']);
        $this->assertDatabaseMissing('user_roles', ['role_id' => $role, 'user_id' => $this->member->id]);
        $this->assertDatabaseMissing('audit_logs', ['reason' => 'Assign assistant']);
    }

    public function test_reviewed_assignment_reason_cannot_change_until_reviewed_again(): void
    {
        $page = Livewire::test(ManageAccess::class)->call('switchTab', 'people')
            ->call('personOpen', $this->member->id)
            ->set('personChanges', [$this->moderator => true])->set('personReason', 'Cover exams')
            ->call('personPreview')->assertHasNoErrors()->assertSee('Cover exams')
            ->set('personReason', 'Changed after review')->call('personSave')->assertHasErrors(['preview']);
        $this->assertFalse($this->member->can('listings.remove'));
        $this->assertDatabaseMissing('audit_logs', ['reason' => 'Changed after review']);

        $page->call('personBack')->assertSet('personReview', null)->assertHasNoErrors()
            ->set('personReason', 'Cover campus event')->call('personPreview')->assertSee('Cover campus event')
            ->call('personSave')->assertHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.grant', 'reason' => 'Cover campus event']);
    }

    public function test_directory_can_find_private_ids_and_filter_by_active_role_department_and_status(): void
    {
        Access::assign($this->admin, $this->member, $this->reviewer, 'Cover', now()->addMinute());
        $page = Livewire::test(ManageAccess::class)->call('switchTab', 'people')
            ->assertSee('Dara Sok')->assertDontSee('demo-student')->assertDontSee('demo-lecturer')
            ->set('peopleSearch', 'demo-lecturer')->assertSee('Sopheak Lim')->assertDontSee('Dara Sok')
            ->set('peopleSearch', 'sopheak')->assertSee('Sopheak Lim')->assertDontSee('Dara Sok')
            ->set('peopleSearch', '')->set('peopleDepartment', 'Architecture')->assertSee('Dara Sok')->assertDontSee('Sopheak Lim')
            ->set('peopleDepartment', '')->set('peopleStatus', 'suspended')->assertDontSee('Dara Sok')
            ->set('peopleStatus', 'active')->set('roleFilter', (string) $this->reviewer)->assertSee('Sopheak Lim')->assertDontSee('Dara Sok');
        $this->travel(2)->minutes();
        $page->call('$refresh')->assertDontSee('Sopheak Lim');
    }

    public function test_drawer_requires_review_and_a_reason_and_applies_only_the_reviewed_changes(): void
    {
        $page = Livewire::test(ManageAccess::class)->call('switchTab', 'people')
            ->call('personOpen', $this->admin->id)->assertHasErrors(['member'])
            ->call('personOpen', $this->member->id)
            ->set('personChanges', [$this->moderator => true])->set('personReason', 'Cover')
            ->call('personSave')->assertHasErrors(['preview'])
            ->set('personReason', '  ')->call('personPreview')->assertHasErrors(['personReason'])
            ->set('personReason', 'Cover')->call('personPreview')->assertHasNoErrors()
            ->set('personChanges', [$this->reviewer => true])->call('personSave')->assertHasErrors(['preview']);
        $this->assertFalse($this->member->can('reports.review'));
        $page->call('personBack')->call('personPreview')->assertHasNoErrors()->call('personSave')->assertHasNoErrors()->assertSet('personId', null);
        $this->assertTrue($this->member->can('reports.review'));
        $this->assertFalse($this->member->can('listings.remove'));
    }

    public function test_grant_and_audit_are_rolled_back_if_the_same_save_would_remove_the_last_permanent_administrator(): void
    {
        $role = DB::table('roles')->where('name', 'Administrator')->value('id');
        Access::assign($this->admin, $this->member, $role, 'Cover', now()->addDays(2));
        $changes = [$role => false, $this->moderator => true];
        $preview = AssignmentReview::preview($this->member, $this->admin, $changes, '', 'Temporary replacement');
        try {
            AssignmentReview::save($this->member, $this->admin, $changes, '', 'Temporary replacement', $preview);
            $this->fail('Removed the last permanent administrator.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('member', $e->errors());
        }
        $this->assertTrue($this->admin->isAdministrator());
        $this->assertDatabaseMissing('user_roles', ['user_id' => $this->admin->id, 'role_id' => $this->moderator]);
        $this->assertDatabaseMissing('audit_logs', ['reason' => 'Temporary replacement']);
    }

    public function test_an_expired_assignment_is_removable_without_changing_active_permissions(): void
    {
        Access::assign($this->admin, $this->member, $this->reviewer, 'Cover', now()->addMinute());
        $this->travel(2)->minutes();
        $changes = [$this->reviewer => false];
        $preview = AssignmentReview::preview($this->admin, $this->member, $changes, '', 'Expired role clean-up');
        $this->assertSame($preview['before'], $preview['after']);
        AssignmentReview::save($this->admin, $this->member, $changes, '', 'Expired role clean-up', $preview);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $this->member->id, 'role_id' => $this->reviewer]);
    }

    public function test_changing_a_filter_returns_the_directory_to_page_one(): void
    {
        foreach (range(1, 8) as $n) {
            User::create(['name' => "Zed $n", 'role' => 'staff', 'department' => 'Library Services', 'university_id' => "test-$n", 'verified_at' => now()]);
        }
        Livewire::test(ManageAccess::class)->call('switchTab', 'people')->assertDontSee('Zed 8')
            ->call('gotoPage', 2, 'peoplePage')->assertSee('Zed 8')->assertDontSee('Sopheak Lim')
            ->set('peopleDepartment', 'Computer Science')->assertSee('Sopheak Lim')->assertDontSee('Zed 8');
    }

    public function test_view_members_finds_expired_assignments_for_cleanup_without_counting_them_as_current(): void
    {
        Access::assign($this->admin, $this->member, $this->reviewer, 'Cover', now()->addMinute());
        $this->travel(2)->minutes();
        Livewire::test(ManageAccess::class)->call('chooseRole', $this->reviewer)->call('viewMembers')
            ->assertDontSee('Sopheak Lim')->assertSee(__('people.show_expired'))
            ->set('peopleExpired', true)->assertSee('Sopheak Lim')->assertDontSee('Dara Sok')
            ->call('personOpen', $this->member->id)->set('personChanges', [$this->reviewer => false])
            ->set('personReason', 'End cover')->call('personPreview')->assertSee(__('people.unchanged'))
            ->call('personSave')->assertHasNoErrors()->assertDontSee('Sopheak Lim')
            ->set('roleFilter', '')->assertSet('peopleExpired', false)->assertSee('Dara Sok');
        $this->assertDatabaseMissing('user_roles', ['user_id' => $this->member->id, 'role_id' => $this->reviewer]);
    }
}
