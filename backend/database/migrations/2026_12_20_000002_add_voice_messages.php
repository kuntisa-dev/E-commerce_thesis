<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('voice_path')->nullable();
            $table->unsignedInteger('voice_ms')->nullable();
            $table->json('voice_peaks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn(['voice_path', 'voice_ms', 'voice_peaks']));
    }
};
