<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Status histories: dagdag na resident_message.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation_status_histories', function (Blueprint $table) {
            $table->text('resident_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reservation_status_histories', function (Blueprint $table) {
            $table->dropColumn('resident_message');
        });
    }
};
