<?php

// Local CLI fixtures only. Never expose a route for changing test assignments.
use App\Models\DonationRequest;
use App\Models\Listing;
use App\Models\User;
use App\Services\Access;
use App\Services\Handoffs;
use App\Services\Membership;
use App\Services\Settings;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (PHP_SAPI !== 'cli' || ! preg_match('/^phsar_test_[a-f0-9]{16}$/D', (string) getenv('DB_DATABASE'))) {
    exit(2);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || DB::connection()->getDriverName() !== 'pgsql'
    || DB::selectOne('select current_database() as name')->name !== getenv('DB_DATABASE')) {
    exit(2);
}

$admin = User::whereDemoRole('admin')->firstOrFail();
$lecturer = User::whereDemoRole('lecturer')->firstOrFail();
$student = User::whereDemoRole('student')->firstOrFail();
$room = DB::table('pickup_locations')->where('name', 'DCS Room')->first();
$role = fn ($name) => DB::table('roles')->where('name', $name)->firstOrFail()->id;
$reason = 'Isolated pilot evaluation';

// Use the identical deadline instant in two independent PostgreSQL sessions.
if ($argv[1] === 'race-setup') {
    $listing = Listing::whereSeedKey('books')->firstOrFail();
    $request = Handoffs::request($student, $listing);
    Handoffs::change($listing->owner, $request, ['action' => 'approve']);
    exit;
}
if (in_array($argv[1], ['race-collect', 'race-expire'])) {
    $request = DonationRequest::latest('id')->firstOrFail();
    Carbon::setTestNow($request->deadline_at);
    if ($argv[1] === 'race-expire') {
        Handoffs::expireDue();
        exit;
    }
    try {
        Handoffs::change($request->listing->owner, $request, ['action' => 'collect']);
    } catch (HttpException $e) {
        if ($e->getStatusCode() === 422) {
            exit;
        }
        throw $e;
    }
    exit(3);
}

match ($argv[1]) {
    'expire' => DB::table('user_roles')->where(['user_id' => $lecturer->id, 'role_id' => $role('Report Reviewer')])
        ->update(['starts_at' => now()->subWeeks(2)->subMinute(), 'ends_at' => now()->subMinute()]),
    'reviewer' => Access::assign($admin, $lecturer, $role('Report Reviewer'), $reason),
    'moderator' => Access::assign($admin, $lecturer, $role('Moderator'), $reason),
    'remove-reviewer' => Access::revoke($admin, $lecturer, $role('Report Reviewer'), $reason),
    'remove-moderator' => Access::revoke($admin, $lecturer, $role('Moderator'), $reason),
    'locations' => Access::assign($admin, $lecturer, $role('Location Manager'), $reason),
    'reopen-room' => Settings::save($lecturer, 'pickup_locations', $room->id, $room->name, '', true, $reason),
    'close-room' => Settings::save($lecturer, 'pickup_locations', $room->id, $room->name, '', false, $reason),
    'suspend' => Membership::suspend($admin, $student, true, $reason),
    'depart' => Membership::eligibility($lecturer, false, $reason),
    'verify' => Membership::eligibility($lecturer, true, $reason),
};
