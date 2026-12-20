<?php

use App\Services\StudyArea;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('study_area', 60)->default('General');
            $table->boolean('study_area_manual')->default(false);
        });

        DB::table('listings')->select('id', 'title')->chunkById(1000, function ($rows) {
            foreach ($rows->groupBy(fn ($row) => StudyArea::forTitle($row->title)) as $area => $group) {
                if ($area !== 'General') {
                    DB::table('listings')->whereIn('id', $group->pluck('id'))->update(['study_area' => $area]);
                }
            }
        });
        Schema::table('listings', fn (Blueprint $table) => $table->index(['study_area', 'created_at', 'id']));
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['study_area', 'created_at', 'id']);
            $table->dropColumn(['study_area', 'study_area_manual']);
        });
    }
};
