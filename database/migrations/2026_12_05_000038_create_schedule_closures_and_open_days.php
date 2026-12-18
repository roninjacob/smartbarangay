<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables schedule_closures (date ranges at lingguhang araw) at schedule_open_days (bukas na araw kahit may lingguhang
 * closure). Dagdag lang: walang binago sa schedules at reservations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_closures', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->json('weekdays')->nullable();
            $table->string('reason', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['start_date', 'end_date']);
        });

        Schema::create('schedule_open_days', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_open_days');
        Schema::dropIfExists('schedule_closures');
    }
};
