<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Access;
use App\Services\Membership;
use App\Services\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->admin = User::whereDemoRole('admin')->firstOrFail();
    }

    public function test_examples_have_their_design_appearance(): void
    {
        foreach ([
            'Administrator' => ['crown', 'purple'],
            'Moderator' => ['shield', 'blue'],
            'Report Reviewer' => ['flag', 'orange'],
            'Location Manager' => ['pin', 'green'],
            'Member' => ['users', 'gray'],
        ] as $name => [$icon, $color]) {
            $this->assertDatabaseHas('roles', compact('name', 'icon', 'color'));
        }
    }

    public function test_migration_backfills_existing_roles_without_removing_grants_or_assignments(): void
    {
        $migration = require database_path('migrations/2026_12_20_000001_add_role_appearance.php');
        $migration->down();
        $id = Permissions::define('Existing role', 'Office coverage', ['panel.access', 'reports.review']);
        $lecturer = User::whereDemoRole('lecturer')->firstOrFail();
        DB::table('user_roles')->insert(['role_id' => $id, 'user_id' => $lecturer->id]);

        $migration->up();

        $this->assertDatabaseHas('roles', ['id' => $id, 'icon' => 'shield', 'color' => 'blue']);
        $this->assertDatabaseHas('roles', ['name' => 'Report Reviewer', 'icon' => 'flag', 'color' => 'orange']);
        $this->assertDatabaseHas('roles', ['name' => 'Location Manager', 'icon' => 'pin', 'color' => 'green']);
        $this->assertTrue($lecturer->can('reports.review'));
    }

    public function test_creating_a_role_persists_its_appearance_with_no_permissions(): void
    {
        $id = Access::create($this->admin, 'Library helpers', 'Help with shared books', 'New term', 'book', 'teal');

        $this->assertSame('book', Access::role($id)['icon']);
        $this->assertSame('teal', Access::role($id)['color']);
        $this->assertSame([], Access::role($id)['keys']);
        $this->assertDatabaseMissing('role_permissions', ['role_id' => $id]);
        $audit = DB::table('audit_logs')->where('action', 'roles.create')->where('target', "Role #$id")->firstOrFail();
        $this->assertSame('teal', json_decode($audit->after, true)['color']);
    }

    public function test_roles_keep_their_appearance_when_editing_without_metadata(): void
    {
        $id = Access::create($this->admin, 'Coordinator', 'Help with campus events', 'New term');

        $this->assertSame('shield', Access::role($id)['icon']);
        $this->assertSame('blue', Access::role($id)['color']);
        $preview = Access::previewRole($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'star', 'rose');
        $this->assertSame('shield', $preview['before']['icon']);
        $this->assertSame('star', $preview['after']['icon']);
        Access::edit($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'Update appearance', $preview, 'star', 'rose');
        Access::edit($this->admin, $id, 'Event coordinator', 'Help with campus events', [], 'Clarify name');

        $this->assertSame('star', Access::role($id)['icon']);
        $this->assertSame('rose', Access::role($id)['color']);
        $audit = DB::table('audit_logs')->where('reason', 'Update appearance')->firstOrFail();
        $this->assertSame('blue', json_decode($audit->before, true)['color']);
        $this->assertSame('rose', json_decode($audit->after, true)['color']);
    }

    public function test_role_appearance_accepts_only_registered_values(): void
    {
        $id = Access::create($this->admin, 'Coordinator', 'Help with campus events', 'New term');
        $this->assertValidationError('icon', fn () => Access::create($this->admin, 'Another role', 'New role', 'New term', 'rocket', 'blue'));
        $this->assertValidationError('color', fn () => Access::previewRole($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'star', '#abc123'));
        $this->assertValidationError('icon', fn () => Access::edit($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'Update appearance', null, '', 'rose'));
    }

    public function test_role_edit_rejects_appearance_changes_since_review(): void
    {
        $id = Access::create($this->admin, 'Coordinator', 'Help with campus events', 'New term');
        $preview = Access::previewRole($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'star', 'rose');
        $this->assertValidationError('preview', fn () => Access::edit($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'Change proposal', $preview, 'key', 'rose'));

        Access::edit($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'Concurrent change', null, 'flag', 'orange');
        $this->assertValidationError('preview', fn () => Access::edit($this->admin, $id, 'Coordinator', 'Help with campus events', [], 'Apply stale proposal', $preview, 'star', 'rose'));
        $this->assertSame('flag', Access::role($id)['icon']);
        $this->assertDatabaseMissing('audit_logs', ['reason' => 'Apply stale proposal']);
    }

    public function test_preview_preserves_overlapping_active_grants_and_excludes_expired_assignments(): void
    {
        $this->freezeTime();
        $role = DB::table('roles')->where('name', 'Report Reviewer')->value('id');
        $moderator = DB::table('roles')->where('name', 'Moderator')->value('id');
        $lecturer = User::whereDemoRole('lecturer')->firstOrFail();
        $student = User::whereDemoRole('student')->firstOrFail();
        $staff = User::whereDemoRole('staff')->firstOrFail();
        Access::assign($this->admin, $lecturer, $role, 'Cover');
        Access::assign($this->admin, $lecturer, $moderator, 'Temporary cover', now()->addMinute());
        Access::assign($this->admin, $student, $role, 'Cover');
        Access::assign($this->admin, $staff, $role, 'Temporary cover', now()->addMinute());
        $this->travel(1)->minute();

        $change = Access::previewRole($this->admin, $role, 'Review team', 'Read reports', ['panel.access']);

        $this->assertSame(['Report Reviewer'], $change['changes'][$lecturer->id]['before']['reports.review']);
        $this->assertArrayNotHasKey('reports.review', $change['changes'][$lecturer->id]['after']);
        $this->assertSame(['Review team'], $change['changes'][$student->id]['after']['panel.access']);
        $this->assertArrayNotHasKey($staff->id, $change['changes']);

        Access::assign($this->admin, $lecturer, $moderator, 'New cover');
        $change = Access::previewRole($this->admin, $role, 'Review team', 'Read reports', ['panel.access']);

        $this->assertSame(['Moderator', 'Report Reviewer'], $change['changes'][$lecturer->id]['before']['reports.review']);
        $this->assertSame(['Moderator'], $change['changes'][$lecturer->id]['after']['reports.review']);
        $this->assertSame(['Member'], $change['changes'][$lecturer->id]['after']['listings.view']);

        Membership::suspend($this->admin, $student, true, 'Pause access');
        $this->assertSame(['name' => $student->name, 'before' => [], 'after' => []], Access::previewRole(
            $this->admin, $role, 'Review team', 'Read reports', ['panel.access'],
        )['changes'][$student->id]);
    }

    public function test_preview_query_count_does_not_grow_for_each_assigned_member(): void
    {
        $id = Access::create($this->admin, 'Campus guides', 'Welcome new students', 'New term');
        $first = User::whereDemoRole('lecturer')->firstOrFail();
        Access::assign($this->admin, $first, $id, 'New term');
        DB::enableQueryLog();
        Access::previewRole($this->admin, $id, 'Campus guides', 'Welcome new students', ['panel.access']);
        $queriesForOneMember = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(1, 30) as $index) {
            $user = User::create([
                'name' => "Member $index",
                'university_id' => "fixture-member-$index",
                'role' => 'student',
                'department' => 'Architecture',
                'verified_at' => now(),
            ]);
            Access::assign($this->admin, $user, $id, 'New term');
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $preview = Access::previewRole($this->admin, $id, 'Campus guides', 'Welcome new students', ['panel.access']);
        $queriesForAllMembers = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(31, $preview['changes']);
        $this->assertSame(['Campus guides'], $preview['changes'][$user->id]['after']['panel.access']);
        $this->assertLessThanOrEqual($queriesForOneMember + 1, $queriesForAllMembers);
    }

    private function assertValidationError(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected a validation error for $field.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
