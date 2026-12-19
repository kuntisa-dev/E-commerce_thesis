<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'listings' => ['owner_id', 'created_at', 'id'],
        'listing_images' => ['listing_id', 'id'],
        'conversations' => ['member_id', 'updated_at', 'id'],
        'messages' => ['conversation_id', 'id'],
        'donation_requests' => ['requester_id', 'id'],
        'notifications' => ['user_id', 'id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->index($columns));
        }
        DB::statement("CREATE INDEX listings_open_recent ON listings (created_at, id) WHERE moderation_status = 'visible' AND status IN ('available', 'reserved')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX listings_open_recent');
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($columns));
        }
    }
};
