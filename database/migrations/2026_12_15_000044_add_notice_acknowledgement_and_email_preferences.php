<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Notifications: important at acknowledged_at; users: email preferences.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            // "Not important" ang existing na notifications, kaya walang lumang lalabas bilang pop-up pagkatapos ng
            // update.
            $table->boolean('important')->default(false);
            $table->timestamp('acknowledged_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_reminders')->default(true);
            $table->boolean('email_office_messages')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['email_reminders', 'email_office_messages']));
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn(['important', 'acknowledged_at']));
    }
};
