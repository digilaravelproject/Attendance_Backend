<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_handovers', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress_percentage')->nullable()->after('reason');
            $table->text('notes')->nullable()->after('progress_percentage');
            $table->string('attachment_path')->nullable()->after('notes');
            $table->string('attachment_name')->nullable()->after('attachment_path');
            $table->string('status', 30)->default('Approved')->after('attachment_name');
        });
    }

    public function down(): void
    {
        Schema::table('task_handovers', function (Blueprint $table) {
            $table->dropColumn(['progress_percentage', 'notes', 'attachment_path', 'attachment_name', 'status']);
        });
    }
};
