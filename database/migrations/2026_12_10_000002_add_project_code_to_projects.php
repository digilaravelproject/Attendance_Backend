<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('project_code', 30)->nullable()->unique()->after('id');
        });

        DB::table('projects')->orderBy('id')->eachById(function ($project) {
            DB::table('projects')->where('id', $project->id)->update([
                'project_code' => sprintf('PRJ-%03d', $project->id),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['project_code']);
            $table->dropColumn('project_code');
        });
    }
};
