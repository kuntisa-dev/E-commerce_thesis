<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Install after SQLite finishes rebuilding the reservation table for its new foreign keys.
        DB::statement("CREATE UNIQUE INDEX one_active_request ON donation_requests (listing_id, requester_id) WHERE status IN ('pending','approved','paused')");
        Schema::create('user_blocks', function (Blueprint $table) {
            $table->foreignId('blocker_id')->constrained('users');
            $table->foreignId('blocked_id')->constrained('users');
            $table->timestamp('created_at');
            $table->primary(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });
        Schema::create('suggestion_attempts', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->index();
            $table->string('outcome');
            $table->unsignedInteger('duration_ms');
            $table->unsignedInteger('cost_micros')->default(0);
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX one_active_request');
        Schema::dropIfExists('suggestion_attempts');
        Schema::dropIfExists('user_blocks');
    }
};
