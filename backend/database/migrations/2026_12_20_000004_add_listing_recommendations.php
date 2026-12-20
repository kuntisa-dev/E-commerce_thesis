<?php

use App\Services\MajorDirectory;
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
            $table->jsonb('study_areas')->default('["General"]');
            $table->unsignedSmallInteger('target_year')->nullable();
        });
        $directory = app(MajorDirectory::class);
        DB::table('listings as l')->join('users as u', 'l.owner_id', '=', 'u.id')
            ->select('l.id', 'l.title', 'l.description', 'l.category', 'l.study_area', 'l.study_area_manual', 'u.role', 'u.major', 'u.department')
            ->chunkById(500, function ($rows) use ($directory) {
                $groups = $rows->groupBy(function ($row) use ($directory) {
                    $program = $row->role === 'student' ? $row->major : $row->department;
                    $areas = $row->study_area_manual ? [$row->study_area]
                        : StudyArea::suggest($row->title, $row->description, $row->category, $directory->area($program));

                    return json_encode($areas, JSON_THROW_ON_ERROR);
                });
                foreach ($groups as $json => $group) {
                    DB::table('listings')->whereIn('id', $group->pluck('id'))->update([
                        'study_areas' => $json, 'study_area' => json_decode($json, true)[0],
                    ]);
                }
            }, 'l.id', 'id');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX listings_study_areas_gin ON listings USING GIN (study_areas jsonb_path_ops)');
        }
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['study_areas', 'target_year']));
    }
};
