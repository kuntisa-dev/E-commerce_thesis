<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'pickup_locations'] as $catalog) {
            Schema::create($catalog, fn (Blueprint $table) => $table->string('name')->primary());
        }
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users');
            $table->string('seed_key')->nullable()->unique();
            $table->string('title')->index();
            $table->text('description');
            $table->string('category')->index();
            $table->foreign('category')->references('name')->on('categories');
            $table->string('location')->index();
            $table->foreign('location')->references('name')->on('pickup_locations');
            $table->enum('condition', ['New', 'Like new', 'Good', 'Fair'])->index();
            $table->enum('type', ['sale', 'donation'])->index();
            $table->decimal('price', 12, 2)->nullable()->index();
            $table->enum('currency', ['USD', 'KHR'])->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->string('collection_times')->nullable();
            $table->text('instructions')->nullable();
            $table->enum('status', ['available', 'reserved', 'sold', 'completed', 'withdrawn', 'removed'])->default('available');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        Schema::create('listing_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained();
            $table->string('path')->unique();
        });
        Schema::create('favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->foreignId('listing_id')->constrained();
            $table->primary(['user_id', 'listing_id']);
        });
        Schema::create('donation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained();
            $table->foreignId('requester_id')->constrained('users');
            $table->enum('status', ['pending', 'approved', 'declined', 'cancelled', 'collected'])->default('pending');
            // SQL permits many NULL entries, preserving historical requests.
            $table->boolean('active')->nullable()->virtualAs("case when status in ('pending','approved') then 1 else null end");
            $table->unique(['listing_id', 'requester_id', 'active'], 'one_active_request');
            $table->index(['listing_id', 'status']);
            $table->timestamps();
        });
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained();
            $table->foreignId('member_id')->constrained('users');
            $table->unique(['listing_id', 'member_id']);
            $table->timestamps();
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained();
            $table->foreignId('sender_id')->constrained('users');
            $table->text('body');
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('listing_id')->constrained();
            $table->foreignId('conversation_id')->nullable()->constrained();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users');
            $table->foreignId('listing_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->text('reason');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users');
            $table->foreignId('report_id')->nullable()->constrained();
            $table->foreignId('listing_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['moderation_actions', 'reports', 'notifications', 'messages', 'conversations', 'donation_requests', 'favorites', 'listing_images', 'listings', 'pickup_locations', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
