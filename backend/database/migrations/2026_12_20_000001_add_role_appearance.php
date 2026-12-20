<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('icon')->default('shield');
            $table->string('color')->default('blue');
        });

        foreach ([
            'Administrator' => ['crown', 'purple'],
            'Member' => ['users', 'gray'],
            'Report Reviewer' => ['flag', 'orange'],
            'Location Manager' => ['pin', 'green'],
        ] as $name => [$icon, $color]) {
            DB::table('roles')->where('name', $name)->update(compact('icon', 'color'));
        }
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['icon', 'color']));
    }
};
