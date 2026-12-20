<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageAccess;
use App\Models\User;
use App\Services\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ManageAccessTest extends TestCase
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
        $this->actingAs($this->admin);
    }

    private function id(string $name): int
    {
        return DB::table('roles')->where('name', $name)->value('id');
    }

    public function test_page_and_livewire_actions_require_current_access(): void
    {
        $this->get('/admin/manage-access')->assertOk()->assertSee('Manage Access')->assertSee('Roles &amp; Permissions', false)->assertSee('Moderator')->assertSee('role="switch"', false);
        Access::assign($this->admin, $this->member, $this->id('Moderator'), 'Pilot');
        $screen = Livewire::test(ManageAccess::class);
        $this->actingAs($this->member)->get('/admin/manage-access')->assertForbidden();
        $screen->call('openRole', 'create')->assertForbidden();
    }

    public function test_protected_and_reserved_grants_cannot_be_changed(): void
    {
        $screen = Livewire::test(ManageAccess::class);
        foreach (['Administrator', 'Member'] as $role) {
            $screen->call('chooseRole', $this->id($role))->call('openRole', 'delete')->assertHasErrors('role');
            $screen->call('reviewRole')->assertHasErrors('role');
        }
        $screen->call('chooseRole', $this->id('Moderator'))->set('keys', ['roles.manage'])->call('reviewRole')->assertHasErrors();
    }

    public function test_creation_stages_chosen_grants_and_saves_after_a_reasoned_review(): void
    {
        $screen = Livewire::test(ManageAccess::class)->call('openRole', 'create')
            ->set('roleName', 'Campus tours')->set('roleDescription', 'Help guests')->set('roleIcon', 'pin')->set('roleColor', 'green')
            ->set('initialKeys', ['panel.access', 'users.view'])->set('reason', 'New service')->call('createRole')
            ->assertHasNoErrors()->assertSet('dialog', 'review')->assertSee('View users');
        $id = $this->id('Campus tours');
        $this->assertSame([], Access::role($id)['keys']);
        $screen->set('reason', '')->call('saveRole')->assertHasErrors('reason');
        $screen->set('reason', 'Needs account search')->call('saveRole')->assertHasNoErrors();
        $this->assertSame(['panel.access', 'users.view'], Access::role($id)['keys']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'roles.edit', 'reason' => 'Needs account search']);
        $screen->call('openRole', 'duplicate')->assertSet('initialKeys', ['panel.access', 'users.view'])
            ->set('roleName', 'Tour backups')->set('reason', 'Coverage')->call('createRole')->assertHasNoErrors()->call('closeDialog')
            ->call('discardRole')->call('openRole', 'delete')->set('reason', 'No backup needed')->call('deleteRole')->assertHasNoErrors();
        $this->assertDatabaseMissing('roles', ['name' => 'Tour backups']);
    }

    public function test_review_includes_overlapping_and_new_grants_and_rechecks_before_saving(): void
    {
        $role = $this->id('Report Reviewer');
        $other = User::where('demo_role', 'student')->firstOrFail();
        Access::assign($this->admin, $other, $role, 'Pilot');
        Access::assign($this->admin, $this->member, $role, 'Pilot');
        Access::assign($this->admin, $other, $this->id('Moderator'), 'Second role');
        $screen = Livewire::test(ManageAccess::class)->call('chooseRole', $role)
            ->set('keys', ['panel.access', 'reports.review', 'reports.resolve'])->call('saveRole')->assertHasErrors('preview')
            ->call('reviewRole')->assertHasNoErrors()->assertSee('Sopheak Lim')->assertSee('Dara Sok')
            ->assertSee('Gains access')->assertSee('No change')->assertSee('Moderator');
        $this->assertFalse($this->member->can('reports.resolve'));
        Access::revoke($this->admin, $other, $this->id('Moderator'), 'Over');
        $screen->set('reason', 'Start duty')->call('saveRole')->assertHasErrors('preview');
        $this->assertFalse($this->member->can('reports.resolve'));
        $screen->call('closeDialog')->call('reviewRole')->set('reason', 'Start duty')->call('saveRole')->assertHasNoErrors();
        $this->assertTrue($this->member->can('reports.resolve'));
        $screen->set('keys', ['panel.access'])->call('reviewRole')->assertSee('Loses access')->set('reason', 'End duty')->call('saveRole')->assertHasNoErrors();
        $this->assertFalse($this->member->can('reports.review'));
    }

    public function test_stale_draft_is_blocked_and_permission_labels_are_editable(): void
    {
        $role = $this->id('Moderator');
        $screen = Livewire::test(ManageAccess::class)->call('chooseRole', $role);
        Access::edit($this->admin, $role, 'Moderation desk', 'Oversee cases', ['panel.access'], 'Duty change');
        $screen->set('keys', [])->call('reviewRole')->assertHasErrors('preview')->call('discardRole')->assertSee('Moderation desk');
        $id = DB::table('permissions')->where('key', 'reports.resolve')->value('id');
        $screen->call('openCatalog')->call('editLabel', $id)->set('permissionLabel', 'Complete reports')
            ->set('reason', 'Clearer wording')->call('saveLabel')->assertHasNoErrors()->assertSee('Complete reports');
        $this->assertDatabaseHas('audit_logs', ['action' => 'permissions.edit', 'target' => 'reports.resolve']);
    }

    public function test_users_and_old_bookmarks_reach_the_same_editor(): void
    {
        $this->get('/admin/roles')->assertOk()->assertSee('role="switch"', false);
        $this->get('/admin/permissions')->assertOk()->assertSee('Permission details')->assertSee('Read reports');
        $this->get('/admin/manage-access?tab=people&person='.$this->member->id)->assertOk()->assertSee('Available roles')->assertSee('Sopheak Lim');
    }

    public function test_operator_supplied_metadata_is_rendered_as_text_in_the_catalog(): void
    {
        DB::table('permissions')->where('key', 'reports.review')->update(['description' => 'access.labels']);
        Livewire::test(ManageAccess::class)->call('openCatalog')->assertSee('access.labels');
    }
}
