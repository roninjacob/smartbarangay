<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Checkin logs: checked_in_reservation_id para isang check-in lang bawat request.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkin_logs', function (Blueprint $table) {
            // Walang limit ang lumang verification attempts; ang explicit na arrival events lang ang unique.
            $table->unsignedBigInteger('checked_in_reservation_id')->nullable()
                ->virtualAs("CASE WHEN verification_result = 'checked_in' THEN reservation_id ELSE NULL END");
            $table->unique('checked_in_reservation_id', 'checkin_logs_one_arrival_unique');
        });
    }

    public function down(): void
    {
        Schema::table('checkin_logs', function (Blueprint $table) {
            $table->dropUnique('checkin_logs_one_arrival_unique');
            $table->dropColumn('checked_in_reservation_id');
        });
    }
};
