<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->string('name')->primary();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('university_id')->unique();
            $table->string('demo_role')->nullable()->unique();
            $table->string('name');
            $table->enum('role', ['student', 'lecturer', 'staff']);
            $table->string('department');
            $table->foreign('department')->references('name')->on('departments');
            $table->boolean('is_admin')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('departments');
    }
};
