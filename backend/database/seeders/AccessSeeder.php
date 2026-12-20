<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Audit;
use App\Services\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }
        DB::transaction(function () {
            User::each(fn (User $user) => Permissions::enroll($user));
            $admin = User::active()->where('demo_role', 'admin')->first();
            if (! $admin || DB::table('audit_logs')->where('action', 'demo.provisioned')->exists()) {
                return;
            }
            Permissions::define('Report Reviewer', 'Read reports and inspect reported items.', ['panel.access', 'reports.review'], icon: 'flag', color: 'orange');
            Permissions::define('Moderator', 'Handle reports and remove violating posts.', ['panel.access', 'reports.review', 'reports.resolve', 'listings.remove'], icon: 'shield', color: 'blue');
            Permissions::define('Location Manager', 'Update campus rooms and pickup instructions.', ['panel.access', 'pickup_locations.manage'], icon: 'pin', color: 'green');
            $role = DB::table('roles')->where('name', 'Administrator')->value('id');
            DB::table('user_roles')->insert(['user_id' => $admin->id, 'role_id' => $role, 'starts_at' => now()]);
            Audit::record(null, 'demo.provisioned', "User #$admin->id", [], ['role' => 'Administrator'], 'Initial local demonstration');
        });
    }
}
