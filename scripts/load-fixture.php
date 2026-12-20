<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

$db = getenv('DB_DATABASE');
if (PHP_SAPI !== 'cli' || ! preg_match('/^phsar_load_[a-f0-9]{16}$/D', (string) $db)
    || getcwd() !== dirname(__DIR__).'/.local/'.$db.'/backend') {
    exit(2);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.host') !== dirname(__DIR__).'/.local/pg'
    || config('database.connections.pgsql.url') || config('database.connections.pgsql.database') !== $db
    || DB::selectOne('select current_database() as name')->name !== $db) {
    exit(2);
}
if (Artisan::call('migrate', ['--seed' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

DB::transaction(function () {
    $majors = array_keys(config('majors'));
    for ($i = 0; $i < 1000; $i++) {
        User::create([
            'university_id' => "load-$i", 'name' => "Student $i", 'role' => 'student',
            'department' => 'Computer Science', 'verified_at' => now(),
            'major' => $majors[$i % count($majors)], 'study_year' => 1 + intdiv($i, count($majors)) % 4,
        ]);
    }

    // Reuse the demo's mix of sales and donations, with distinct posts per owner.
    $withAreas = DB::getSchemaBuilder()->hasColumn('listings', 'study_areas');
    $areaFields = $withAreas ? ', study_area, study_areas, target_year' : '';
    $areaValues = $withAreas ? ', l.study_area, l.study_areas, 1 + (u.id % 4)' : '';
    DB::statement(<<<SQL
        INSERT INTO listings (owner_id, title, description, category, location, condition, type,
                              price, currency, quantity, collection_times, instructions, created_at, updated_at{$areaFields})
        SELECT u.id, l.title || ' #' || u.id, l.description, l.category, l.location, l.condition, l.type,
               l.price, l.currency, l.quantity, l.collection_times, l.instructions,
               now() - (u.id * 13 + l.id) * interval '1 minute', now(){$areaValues}
        FROM users u CROSS JOIN (SELECT * FROM listings WHERE seed_key IS NOT NULL ORDER BY id LIMIT 10) l
        WHERE u.university_id LIKE 'load-%'
        SQL);
    // Photo metadata exercises eager loading and URL serialization. No image downloads.
    DB::statement("INSERT INTO listing_images (listing_id, path) SELECT id, 'load/' || id || '.webp' FROM listings WHERE seed_key IS NULL");
    DB::statement(<<<'SQL'
        INSERT INTO conversations (listing_id, member_id, created_at, updated_at)
        SELECT l.id, u.id, now(), now() FROM users u CROSS JOIN listings l
        WHERE u.university_id LIKE 'load-%' AND l.seed_key = 'laptop'
        SQL);
    DB::statement(<<<'SQL'
        INSERT INTO messages (conversation_id, sender_id, body, created_at, updated_at)
        SELECT c.id, l.owner_id, 'Chat ' || c.id || ' pickup time ' || n, now(), now()
        FROM conversations c JOIN listings l ON c.listing_id = l.id CROSS JOIN generate_series(1, 30) n
        SQL);
    DB::statement(<<<'SQL'
        INSERT INTO notifications (user_id, listing_id, conversation_id, body, created_at, updated_at)
        SELECT c.member_id, c.listing_id, c.id, 'New message ' || n, now(), now()
        FROM conversations c CROSS JOIN generate_series(1, 30) n
        SQL);
});
DB::statement('ANALYZE');

// The CLI fixture creates database sessions. Web requests use encrypted
// cookies, normal authorization checks and CSRF protection.
$session = app('session.store');
$clients = [];
$students = User::join('conversations', 'member_id', '=', 'users.id')
    ->orderBy('users.id')->limit(175)->get(['users.*', 'conversations.id as chat', 'listing_id']);
foreach ($students as $student) {
    // Give login a fresh ID so its session rotation cannot remove an earlier student's session.
    $session->regenerate();
    Auth::guard('web')->login($student);
    $session->save();
    $prefix = CookieValuePrefix::create($session->getName(), app('encrypter')->getKey());
    $clients[] = [
        'id' => $student->id,
        'cookie' => $session->getName().'='.rawurlencode(Crypt::encryptString($prefix.$session->getId())),
        'csrf' => $session->token(),
        'chat' => $student->chat,
        'listing' => $student->listing_id,
    ];
}
file_put_contents(storage_path('students.json'), json_encode($clients, JSON_THROW_ON_ERROR));
