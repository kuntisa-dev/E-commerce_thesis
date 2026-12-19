<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel's SQLite table rebuild loses the predicate of one_active_request.
        // SQLite supports adding a nullable foreign key directly.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE donation_requests ADD COLUMN pickup_location_id INTEGER REFERENCES pickup_locations(id)');
        }
        Schema::table('donation_requests', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable();
            if (DB::getDriverName() !== 'sqlite') {
                $table->foreignId('pickup_location_id')->nullable()->constrained();
            }
            $table->string('location')->nullable();
            $table->string('collection_times')->nullable();
            $table->timestamp('deadline_at')->nullable()->index();
            $table->string('pause_reason')->nullable();
            $table->json('proposal')->nullable();
        });
        Schema::create('donation_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_request_id')->constrained();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->string('reason');
            $table->string('location')->nullable();
            $table->string('collection_times')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->json('proposal')->nullable();
            $table->timestamp('created_at');
        });
        Schema::table('notifications', fn (Blueprint $table) => $table->string('action')->nullable());
        Schema::table('listings', function (Blueprint $table) {
            $table->enum('moderation_status', ['visible', 'removed'])->default('visible');
        });
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('reports');
            $table->text('details')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->timestamp('escalated_at')->nullable();
        });
        Schema::table('moderation_actions', function (Blueprint $table) {
            $table->text('reason')->nullable();
        });
        Schema::create('review_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moderation_action_id')->unique()->constrained();
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->text('reason');
            $table->timestamp('escalated_at')->nullable();
            $table->foreignId('decision_id')->nullable()->constrained('moderation_actions');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_requests');
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn('action'));
        Schema::table('moderation_actions', fn (Blueprint $table) => $table->dropColumn('reason'));
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['details', 'escalated_at']);
        });
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('moderation_status'));
        Schema::dropIfExists('donation_request_events');
        Schema::table('donation_requests', function (Blueprint $table) {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropColumn('pickup_location_id');
            } else {
                $table->dropConstrainedForeignId('pickup_location_id');
            }
            $table->dropIndex(['deadline_at']);
            $table->dropColumn(['approved_at', 'location', 'collection_times', 'deadline_at', 'pause_reason', 'proposal']);
        });
    }
};
