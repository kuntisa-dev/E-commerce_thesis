<?php

namespace Tests\Feature;

use App\Filament\Pages\AuditHistory;
use App\Filament\Pages\ManageAccess;
use App\Filament\Pages\Permissions;
use App\Filament\Pages\Roles;
use App\Filament\Pages\Users;
use App\Models\User;
use App\Services\Access;
use App\Services\Membership;
use App\Services\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->admin = User::where('demo_role', 'admin')->firstOrFail();
        $this->member = User::where('demo_role', 'lecturer')->firstOrFail();
    }

    private function role(string $name): int
    {
        return DB::table('roles')->where('name', $name)->value('id');
    }

    private function rejects(callable $action): void
    {
        try {
            $action();
            $this->fail('Accepted a prohibited change.');
        } catch (ValidationException|AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_member_permission_and_public_identity_are_independent_of_affiliation(): void
    {
        foreach (User::where('demo_role', '!=', 'admin')->get() as $user) {
            $this->assertTrue($user->can('listings.create'));
            $this->assertTrue($user->can('requests.decide'));
            $this->assertTrue($user->can('ai.listings.suggest'));
            $this->assertFalse($user->can('reports.review'));
            $this->actingAs($user)->get('/admin')->assertForbidden();
            $this->getJson('/api/management/session')->assertForbidden();
        }
        $this->assertEqualsCanonicalizing(['id', 'name', 'department', 'role'], array_keys($this->admin->toArray()));
        $this->actingAs($this->admin, 'web')->get('/admin')->assertOk()->assertHeaderContains('Cache-Control', 'no-store')->assertSee('Active members')->assertSee('No data')->assertDontSee('demo-admin');
        foreach (['users', 'roles', 'permissions', 'settings', 'audit-history'] as $page) {
            $this->get("/admin/$page")->assertOk();
        }
    }

    public function test_modules_alone_cannot_open_panel_and_panel_alone_leaks_no_counts(): void
    {
        $role = Access::create($this->admin, 'Observer', 'Limited access', 'Pilot');
        Access::assign($this->admin, $this->member, $role, 'Pilot');
        $this->assertFalse($this->member->can('panel.access'));
        Access::edit($this->admin, $role, 'Observer', 'Limited access', ['users.view'], 'Pilot');
        $this->assertFalse($this->member->can('users.view'));
        $this->actingAs($this->member)->get('/admin/users')->assertForbidden();
        Access::edit($this->admin, $role, 'Observer', 'Limited access', ['panel.access'], 'Pilot');
        $this->get('/admin')->assertOk()->assertDontSee('Active members')->assertDontSee('Open reports')->assertDontSee('No data');
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/audit-history')->assertForbidden();
        $this->rejects(fn () => Membership::suspend($this->member, $this->admin, true, 'Test'));
    }

    public function test_overlap_and_expiration_are_enforced_without_signing_out(): void
    {
        $review = $this->role('Report Reviewer');
        $moderator = $this->role('Moderator');
        Access::assign($this->admin, $this->member, $review, 'Cover', now()->addWeeks(2));
        Access::assign($this->admin, $this->member, $moderator, 'Trial');
        $this->assertTrue($this->member->can('listings.remove'));
        $this->assertFalse($this->member->can('users.suspend'));
        $this->actingAs($this->member)->get('/admin')->assertOk();
        Access::revoke($this->admin, $this->member, $moderator, 'Done');
        $this->assertFalse($this->member->can('listings.remove'));
        $this->assertTrue($this->member->can('reports.review'));
        $this->getJson('/api/management/session')->assertSuccessful();
        $this->travel(2)->weeks();
        $this->get('/admin')->assertForbidden();
        $this->assertFalse($this->member->can('reports.review'));
        $this->assertTrue($this->member->can('listings.view'));
        Access::assign($this->admin, $this->member, $review, 'Renewed');
        $this->assertTrue($this->member->can('reports.review'));
    }

    public function test_role_editor_previews_both_operators_and_rechecks_changes_before_applying(): void
    {
        $second = User::where('demo_role', 'student')->firstOrFail();
        $role = $this->role('Report Reviewer');
        Access::assign($this->admin, $this->member, $role, 'Cover');
        Access::assign($this->admin, $second, $role, 'Cover');
        $this->actingAs($this->admin);
        $editor = Livewire::test(Roles::class)->call('chooseRole', $role)->set('keys', ['panel.access'])->set('reason', 'End cover')
            ->call('reviewRole')->assertSee('Sopheak Lim')->assertSee('Dara Sok')->assertSee('Read reports');
        $this->assertTrue($this->member->can('reports.review'));
        $editor->call('saveRole')->assertHasNoErrors();
        $this->assertFalse($this->member->can('reports.review'));
        $this->assertFalse($second->can('reports.review'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'roles.edit', 'reason' => 'End cover']);
        $this->seed();
        $this->assertFalse($second->can('reports.review'));
    }

    public function test_assignments_reject_self_edits_duplicate_reserved_and_unregistered_grants(): void
    {
        $role = $this->role('Moderator');
        Access::assign($this->admin, $this->member, $role, 'Cover');
        $this->rejects(fn () => Access::assign($this->admin, $this->member, $role, 'Duplicate'));
        $this->rejects(fn () => Access::assign($this->admin, $this->admin, $role, 'Self'));
        $this->rejects(fn () => Access::assign($this->member, $this->admin, $role, 'Escalate'));
        $this->rejects(fn () => Access::delete($this->admin, $role, 'Assigned'));
        $this->rejects(fn () => Access::delete($this->admin, $this->role('Administrator'), 'Protected'));
        $this->rejects(fn () => Access::revoke($this->admin, $this->member, $this->role('Member'), 'Protected'));
        $this->rejects(fn () => Access::edit($this->admin, $this->role('Member'), 'New', 'New', [], 'Protected'));
        foreach (['roles.manage', 'permissions.manage', 'users.assign_roles', 'secret.permission'] as $key) {
            $this->rejects(fn () => Access::edit($this->admin, $role, 'Mod', 'Test', [$key], 'Invalid'));
        }
        $this->assertTrue($this->member->can('listings.remove'));
    }

    public function test_departure_is_final_for_grants_but_reverification_restores_marketplace(): void
    {
        $this->rejects(fn () => Membership::suspend($this->admin, $this->admin, true, 'Last administrator'));
        Membership::eligibility($this->admin, false, 'Departed');
        $this->assertFalse($this->admin->fresh()->isActive());
        $this->seed();
        Membership::eligibility($this->admin, true, 'Returned');
        $this->seed();
        $this->assertFalse($this->admin->fresh()->can('panel.access'));
        $this->assertTrue($this->admin->fresh()->can('listings.create'));
        $this->artisan('access:administrator', ['user' => $this->member->id])->assertSuccessful();
        $this->artisan('access:administrator', ['user' => $this->admin->id])->assertFailed();
        $this->assertTrue($this->member->isAdministrator());
    }

    public function test_suspension_and_audit_require_separate_permissions_and_history_is_filterable(): void
    {
        Access::assign($this->admin, $this->member, $this->role('Administrator'), 'Second operator');
        Access::revoke($this->admin, $this->member, $this->role('Administrator'), 'End shift');
        $this->assertFalse($this->member->can('panel.access'));
        $this->actingAs($this->admin);
        Livewire::test(Users::class)->set('search', 'demo-lecturer')->assertSee('Sopheak Lim')->assertDontSee('Dara Sok')
            ->call('select', $this->member->id)->set('reason', 'Repeated spam')->call('suspend', true)->assertHasNoErrors();
        $this->postJson('/api/demo-login', ['role' => 'lecturer'])->assertForbidden();
        $this->assertFalse($this->member->fresh()->can('listings.create'));
        Membership::suspend($this->admin, $this->member, false, 'Resolved');
        $this->assertTrue($this->member->fresh()->can('listings.create'));
        Livewire::test(AuditHistory::class)->set('action', 'users.suspend')->assertSee('Repeated spam')->assertDontSee('Resolved')->assertDontSee('demo-lecturer');
    }

    public function test_active_catalog_changes_preserve_existing_listings_and_history(): void
    {
        Access::assign($this->admin, $this->member, $this->role('Location Manager'), 'Cover');
        $books = DB::table('categories')->where('name', 'Books')->value('id');
        $room = DB::table('pickup_locations')->where('name', 'DCS Room')->value('id');
        $this->rejects(fn () => Settings::save($this->member, 'categories', $books, 'Books', '', false, 'Unauthorised'));
        Settings::save($this->admin, 'categories', $books, 'Textbooks', '', true, 'Clarify');
        Settings::save($this->member, 'pickup_locations', $room, 'DCS Room', 'Repairs', false, 'Closure');
        $this->seed();
        $this->assertDatabaseMissing('categories', ['name' => 'Books']);
        $this->assertDatabaseHas('listings', ['category' => 'Textbooks', 'location' => 'DCS Room']);
        $this->assertDatabaseHas('audit_logs', ['reason' => 'Closure', 'actor_id' => $this->member->id]);
        $this->actingAs($this->member)->getJson('/api/options')->assertJsonMissing(['DCS Room'])->assertJsonFragment(['Textbooks']);
        Settings::save($this->member, 'pickup_locations', $room, 'DCS Room', 'Use the west entrance', true, 'Reopen');
        $this->getJson('/api/options')->assertJsonPath('location_instructions.DCS Room', 'Use the west entrance');
    }

    public function test_rates_exclude_unapproved_cancellations_and_immature_chats_and_require_both_permissions(): void
    {
        $books = DB::table('listings')->where('seed_key', 'books')->value('id');
        foreach (['collected', 'expired', 'cancelled', 'cancelled'] as $i => $status) {
            DB::table('donation_requests')->insert(['listing_id' => $books, 'requester_id' => $this->member->id, 'status' => $status,
                'approved_at' => $i === 3 ? null : now()->subDays(3), 'updated_at' => now()->subDay()]);
        }
        $laptop = DB::table('listings')->where('seed_key', 'laptop')->value('id');
        foreach (User::where('demo_role', '!=', 'lecturer')->orderBy('id')->get() as $i => $buyer) {
            $start = now()->subHours($i === 2 ? 12 : 48);
            $chat = DB::table('conversations')->insertGetId(['listing_id' => $laptop, 'member_id' => $buyer->id, 'created_at' => $start]);
            DB::table('messages')->insert(['conversation_id' => $chat, 'sender_id' => $this->member->id, 'body' => 'Secret reply', 'created_at' => $start->copy()->addHours($i === 0 ? 24 : 25)]);
        }
        $role = Access::create($this->admin, 'Analyst', 'Review aggregate data', 'Pilot');
        Access::assign($this->admin, $this->member, $role, 'Pilot');
        Access::edit($this->admin, $role, 'Analyst', 'Review aggregate data', ['panel.access', 'metrics.view'], 'Pilot');
        $this->actingAs($this->member)->get('/admin')->assertOk()->assertDontSee('Seller replies');
        Access::edit($this->admin, $role, 'Analyst', 'Review aggregate data', ['panel.access', 'metrics.view', 'dashboard.view'], 'Pilot');
        $this->get('/admin')->assertOk()->assertSee('33.3%')->assertSee('50%')->assertDontSee('Secret reply')->assertDontSee('Open reports')->assertDontSee('Active members');
    }

    public function test_assignment_preview_is_required_and_identifies_permissions_retained_from_another_role(): void
    {
        $role = $this->role('Report Reviewer');
        $mod = $this->role('Moderator');
        Access::assign($this->admin, $this->member, $role, 'Cover');
        Access::assign($this->admin, $this->member, $mod, 'Cover');
        $this->actingAs($this->admin);
        Livewire::test(ManageAccess::class)->call('switchTab', 'people')->call('personOpen', $this->member->id)->set('personChanges', [$mod => false])->set('personReason', 'Finished')
            ->call('personSave')->assertHasErrors(['preview'])->call('personPreview')->assertSee('Report Reviewer')->assertSee('Remove listings')
            ->call('personSave')->assertHasNoErrors();
        $this->assertTrue($this->member->can('reports.review'));
        $this->assertFalse($this->member->can('listings.remove'));
    }

    public function test_catalog_edit_preserves_registered_keys_and_protected_grants(): void
    {
        $id = DB::table('permissions')->where('key', 'reports.review')->value('id');
        $this->actingAs($this->admin);
        Livewire::test(Permissions::class)->call('editLabel', $id)->set('permissionLabel', 'Inspect cases')->set('permissionDescription', 'Review open cases')
            ->set('reason', 'Clarity')->call('saveLabel')->assertHasNoErrors()->assertSee('Inspect cases');
        $this->assertDatabaseHas('permissions', ['key' => 'reports.review', 'label' => 'Inspect cases']);
        $this->assertTrue($this->admin->can('reports.review'));
    }

    public function test_term_review_finds_active_operators_and_members_who_lost_eligibility(): void
    {
        $role = $this->role('Moderator');
        Access::assign($this->admin, $this->member, $role, 'Practice');
        $this->actingAs($this->admin);
        Livewire::test(Users::class)->set('roleFilter', (string) $role)->assertSee('Sopheak Lim')->assertDontSee('Dara Sok');
        $this->artisan('access:membership', ['user' => $this->member->id, 'action' => 'depart', 'reason' => 'Graduated'])->assertSuccessful();
        Livewire::test(Users::class)->set('roleFilter', (string) $role)->assertDontSee('Sopheak Lim');
        Livewire::test(Users::class)->set('status', 'departed')->assertSee('Sopheak Lim')->assertDontSee('Dara Sok');
        $this->artisan('access:membership', ['user' => $this->member->id, 'action' => 'verify', 'reason' => 'Enrolled'])->assertSuccessful();
        $this->assertFalse($this->member->fresh()->can('panel.access'));
    }

    public function test_stale_preview_and_expired_livewire_access_fail_closed(): void
    {
        $role = $this->role('Moderator');
        Access::assign($this->admin, $this->member, $role, 'Practice');
        $this->actingAs($this->admin);
        $screen = Livewire::test(Roles::class)->call('chooseRole', $role)->set('keys', [])->set('reason', 'End coverage')->call('reviewRole');
        $second = User::whereDemoRole('student')->firstOrFail();
        Access::assign($this->admin, $second, $role, 'New operator');
        $screen->call('saveRole')->assertHasErrors(['preview']);
        $this->assertTrue($second->can('reports.review'));
        $id = Access::create($this->admin, 'Temp', 'Short assignment', 'Rotation');
        Access::edit($this->admin, $id, 'Temp', 'Short assignment', ['panel.access', 'users.view'], 'Rotation');
        Access::assign($this->admin, $second, $id, 'Rotation', now()->addMinute());
        $this->actingAs($second);
        $page = Livewire::test(Users::class)->assertSee('Dara Sok');
        $this->travel(2)->minutes();
        $this->assertTrue($second->can('panel.access'));
        $page->call('select', $this->member->id)->assertForbidden();
    }

    public function test_last_administrator_cannot_be_suspended_by_delegated_account_manager(): void
    {
        $id = Access::create($this->admin, 'Account manager', 'Review accounts', 'Rotation');
        Access::edit($this->admin, $id, 'Account manager', 'Review accounts', ['panel.access', 'users.view', 'users.suspend'], 'Rotation');
        Access::assign($this->admin, $this->member, $id, 'Rotation');
        $this->assertTrue($this->member->can('users.suspend'));
        $this->rejects(fn () => Membership::suspend($this->member, $this->admin, true, 'Last admin'));
        $this->assertTrue($this->admin->fresh()->isAdministrator());
    }

    public function test_private_identifiers_and_phone_numbers_are_removed_from_freeform_audit_reasons(): void
    {
        Access::assign($this->admin, $this->member, $this->role('Moderator'), 'Cover for demo-student at 012 345 678');
        $reason = DB::table('audit_logs')->where('action', 'users.grant')->value('reason');
        $this->assertStringContainsString('Cover', $reason);
        $this->assertStringNotContainsString('demo-student', $reason);
        $this->assertStringNotContainsString('012 345 678', $reason);
    }

    public function test_assignment_editor_converts_cambodia_end_dates_to_utc(): void
    {
        $this->actingAs($this->admin);
        $date = now()->addWeeks(2)->startOfMinute();
        $form = Livewire::test(ManageAccess::class)->call('switchTab', 'people')->call('personOpen', $this->member->id)->set('personChanges', [$this->role('Moderator') => true])
            ->set('personExpiry', $date->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'))->set('personReason', 'Pilot');
        $form->call('personPreview')->assertHasNoErrors()->call('personSave')->assertHasNoErrors();
        $this->assertDatabaseHas('user_roles', ['role_id' => $this->role('Moderator'), 'user_id' => $this->member->id, 'ends_at' => $date->toDateTimeString()]);
        $this->assertTrue($this->member->can('reports.review'));
        $this->travelTo($date);
        $this->assertFalse($this->member->can('reports.review'));
    }
}
