<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designations', function (Blueprint $table) {
            $table->dropColumn('hierarchy_level');
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('department');
        });

        Schema::create('country', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 10)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('state', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained('country')->cascadeOnDelete();
            $table->string('lgd_code', 20)->unique();
            $table->string('name');
            $table->string('local_name')->nullable();
            $table->string('type', 10)->nullable();
            $table->timestamps();
            $table->index(['country_id', 'name']);
        });

        Schema::create('city', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained('state')->cascadeOnDelete();
            $table->string('lgd_code', 20)->unique();
            $table->string('name');
            $table->string('type_code', 20)->nullable();
            $table->string('type')->nullable();
            $table->string('district_code', 20)->nullable();
            $table->string('district_name')->nullable();
            $table->timestamps();
            $table->index(['state_id', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('country_id')->nullable()->after('country')->constrained('country')->nullOnDelete();
            $table->foreignId('state_id')->nullable()->after('country_id')->constrained('state')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->after('state_id')->constrained('city')->nullOnDelete();
            $table->string('label', 100)->nullable()->after('employee_type');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->boolean('alternate_off_enabled')->default(false)->after('working_days');
            $table->string('alternate_off_day', 10)->nullable()->after('alternate_off_enabled');
            $table->string('alternate_off_pattern', 20)->nullable()->after('alternate_off_day');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['alternate_off_enabled', 'alternate_off_day', 'alternate_off_pattern']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('city_id');
            $table->dropConstrainedForeignId('state_id');
            $table->dropConstrainedForeignId('country_id');
            $table->dropColumn('label');
        });

        Schema::dropIfExists('city');
        Schema::dropIfExists('state');
        Schema::dropIfExists('country');

        Schema::table('roles', function (Blueprint $table) {
            $table->string('department')->nullable()->after('name');
        });

        Schema::table('designations', function (Blueprint $table) {
            $table->string('hierarchy_level', 20)->nullable()->after('name');
        });
    }
};
