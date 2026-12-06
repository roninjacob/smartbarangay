<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prompt 04b (additive only): weekly office hours (a morning and an afternoon session per weekday) and a
 * `source` marker on schedules. Existing schedules keep source = null (made by hand).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('office_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday');
            $table->string('session', 10);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('capacity');
            $table->timestamps();
            $table->unique(['weekday', 'session']);
        });
        Schema::table('schedules', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        Schema::dropIfExists('office_hours');
    }
};
